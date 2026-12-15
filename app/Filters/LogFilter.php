<?php

namespace App\Filters;

use App\Libraries\PoTracker;
use App\Libraries\SystemLock;
use App\Models\SystemLogModel;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * System log. Writes one row for every action (any request that is not a GET: saves, deletes, sign-ins…),
 * for every API call (GET included), and for any page that fails or is refused. Page views are not logged.
 * Request bodies are never stored (no passwords, no form data): only who, what, when, the result and its message.
 *
 * After every action (not a GET) the POs are compared too (Libraries/PoTracker): each change of a PO is saved with
 * who made it and this log row. Before the action they are compared once more, so a change made some other way
 * (a page that saves on open, a script…) is not credited to the user of this action.
 */
class LogFilter implements FilterInterface
{
    /** Who was signed in when the request started (logout clears the session before the answer). */
    private static ?array $who = null;

    public function before(RequestInterface $request, $arguments = null)
    {
        $path = trim($request->getUri()->getRoutePath(), '/');
        if (self::tracksPos($request, $path)) {
            PoTracker::run(null, 'Found before ' . strtoupper($request->getMethod()) . ' /' . $path . ' (not made by a logged action)');
        }
        if (str_starts_with($path, 'api/')) {
            return; // the API has no session
        }
        self::$who = session()->get('user_id')
            ? ['id' => (int) session('user_id'), 'name' => (string) session('user_name'), 'role' => (string) session('user_role')]
            : null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        $logId = null;
        $who   = self::$who;
        try {
            [$logId, $who] = $this->write($request, $response);
        } catch (\Throwable $e) {
            log_message('error', 'System log could not be written: ' . $e->getMessage());
        }

        $path = trim($request->getUri()->getRoutePath(), '/');
        if (self::tracksPos($request, $path)) {
            if ($who === null && str_starts_with($path, 'sign/')) {
                $who = ['id' => null, 'name' => 'Customer (signature link)', 'role' => null];
            }
            PoTracker::run($who, strtoupper($request->getMethod()) . ' /' . $path, $logId);
        }
    }

    /** POs are compared around every action (not a GET), except signing in and out. */
    private static function tracksPos(RequestInterface $request, string $path): bool
    {
        $first = explode('/', $path)[0];

        return strtoupper($request->getMethod()) !== 'GET' && ! in_array($first, ['login', 'logout'], true);
    }

    /** @return array{0: ?int, 1: ?array} the new log row and who made the action */
    private function write(RequestInterface $request, ResponseInterface $response): array
    {
        $method = strtoupper($request->getMethod());
        $path   = trim($request->getUri()->getRoutePath(), '/');
        $first  = explode('/', $path)[0];
        $api    = str_starts_with($path, 'api/');
        $status = $response->getStatusCode();

        // The emergency lock switch is never logged.
        $login = $first === 'login' && $method === 'POST' ? trim((string) $request->getPost('login')) : '';
        if ($login !== '' && SystemLock::isLockLogin($login)) {
            return [null, null];
        }

        [$message, $failed] = $this->outcome($response, ! $api);
        $failed = $failed || $status >= 400;

        // Plain page views are not logged, unless they failed or were refused.
        if (! $api && $method === 'GET' && $first !== 'logout' && ! $failed) {
            return [null, self::$who];
        }
        if ($first === 'logs' || $first === 'system-log') {
            return [null, self::$who]; // reading the log itself
        }

        $who     = self::$who;
        $details = ['agent' => mb_substr((string) $request->getUserAgent(), 0, 200)];
        $query   = (string) $request->getUri()->getQuery();
        if ($query !== '') {
            $details['query'] = mb_substr($query, 0, 300);
        }

        if ($api) {
            $source = 'api';
            // The API signs in on every call: record the account it used (never the password).
            $apiLogin = $this->basicLogin($request);
            if ($apiLogin !== '') {
                $details['login'] = mb_substr($apiLogin, 0, 150);
                $u = (new \App\Models\UserModel())->select('id, name, role')->groupStart()->where('username', $apiLogin)->orWhere('email', $apiLogin)->groupEnd()->first();
                if ($u) {
                    $who = ['id' => (int) $u['id'], 'name' => (string) $u['name'], 'role' => (string) $u['role']];
                }
            }
        } elseif (in_array($first, ['login', 'logout'], true)) {
            $source = 'auth';
            if ($first === 'login') {
                if ($login !== '') {
                    $details['login'] = mb_substr($login, 0, 150);
                }
                $now = session()->get('user_id');
                if ($now) {
                    $who     = ['id' => (int) $now, 'name' => (string) session('user_name'), 'role' => (string) session('user_role')];
                    $message = $message ?? 'Signed in.';
                } else {
                    $failed = true;
                }
            } else {
                $message = 'Signed out.';
            }
        } else {
            $source = 'app';
        }

        $model = new SystemLogModel();
        $model->insert([
            'created_at' => date('Y-m-d H:i:s'),
            'source'     => $source,
            'method'     => $method,
            'path'       => mb_substr($path === '' ? '/' : $path, 0, 255),
            'module'     => $api ? (explode('/', $path)[2] ?? 'api') : ($first !== '' ? $first : 'home'),
            'status'     => $status,
            'ok'         => $failed ? 0 : 1,
            'user_id'    => $who['id'] ?? null,
            'user_name'  => $who['name'] ?? null,
            'user_role'  => $who['role'] ?? null,
            'ip'         => (string) $request->getIPAddress(),
            'message'    => $message !== null ? mb_substr($message, 0, 2000) : null,
            'details'    => json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
        $logId = (int) $model->getInsertID() ?: null;
        if (random_int(1, 200) === 1) {
            $model->prune();
        }

        return [$logId, $who];
    }

    /**
     * The message the user got and whether it was an error: from a JSON answer (ok / message / error / errors)
     * or from the flash messages a redirect carries (success / notice / error / errors).
     *
     * @return array{0:?string,1:bool}
     */
    private function outcome(ResponseInterface $response, bool $useSession): array
    {
        $type = $response->getHeaderLine('Content-Type');
        if (str_contains($type, 'json')) {
            $j = json_decode((string) $response->getBody(), true);
            if (is_array($j)) {
                $errs = $j['errors'] ?? null;
                if (is_array($errs) && $errs) {
                    return [implode(' · ', array_map('strval', array_slice($errs, 0, 10))), true];
                }
                if (! empty($j['error'])) {
                    return [(string) $j['error'], true];
                }
                $ok  = ! array_key_exists('ok', $j) || (bool) $j['ok'];
                $msg = $j['message'] ?? (isset($j['po_number']) ? 'PO ' . $j['po_number'] . (isset($j['status']) ? ' · ' . $j['status'] : '') : null);

                return [is_string($msg) ? $msg : null, ! $ok];
            }
        }

        if (! $useSession) {
            return [null, false];
        }
        $session = session();
        $errs    = $session->getFlashdata('errors');
        if (is_array($errs) && $errs) {
            return [implode(' · ', array_map('strval', array_slice($errs, 0, 10))), true];
        }
        if (is_string($errs) && $errs !== '') {
            return [$errs, true];
        }
        $err = $session->getFlashdata('error');
        if (is_string($err) && $err !== '') {
            return [$err, true];
        }
        foreach (['success', 'notice', 'message'] as $k) {
            $v = $session->getFlashdata($k);
            if (is_string($v) && $v !== '') {
                return [$v, false];
            }
        }

        return [null, false];
    }

    private function basicLogin(RequestInterface $request): string
    {
        $header = $request->getHeaderLine('Authorization');
        if (stripos($header, 'Basic ') === 0) {
            $decoded = base64_decode(trim(substr($header, 6)), true);
            if ($decoded !== false && str_contains($decoded, ':')) {
                return trim(explode(':', $decoded, 2)[0]);
            }
        }

        return trim((string) $request->getServer('PHP_AUTH_USER'));
    }
}
