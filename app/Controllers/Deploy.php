<?php

namespace App\Controllers;

use App\Models\UserModel;

/**
 * Deploy: the original admin uploads one of the update packages (zip) and the app copies its files into app/ and
 * public/, instead of uploading them by FTP. Each upload asks the admin's password again; the package is checked
 * first (only app/ and public/, never .env, .htaccess, writable/, public/uploads/ or server config) and listed
 * before anything changes. The files replaced are backed up in writable/deploys/<id>/backup so a deploy can be
 * rolled back. Migrations in the package run on apply (like `php spark migrate`, listing which ran); pending
 * migrations can also be run from the Deploy page. Loose SQL files run only when ticked.
 */
class Deploy extends BaseController
{
    private const MAX_BYTES = 25 * 1024 * 1024;

    /** Only these kinds of files are written. */
    private const EXTENSIONS = ['php', 'html', 'htm', 'css', 'js', 'json', 'map', 'svg', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'ico', 'woff', 'woff2', 'ttf', 'txt', 'xml', 'csv'];

    /** Files of this server that a package never replaces. */
    private const BLOCKED = ['app/Config/Database.php', 'app/Config/App.php', 'app/Config/Email.php', 'public/index.php'];

    private function dir(string $id = ''): string
    {
        return WRITEPATH . 'deploys' . ($id !== '' ? '/' . $id : '');
    }

    private function allowed(): ?\CodeIgniter\HTTP\RedirectResponse
    {
        if (! UserModel::isProtected((int) session('user_id'))) {
            return redirect()->to('/dashboard')->with('errors', ['Only the original admin can deploy updates.']);
        }

        return null;
    }

    private function passwordOk(): bool
    {
        $user = (new UserModel())->find((int) session('user_id'));

        return $user && password_verify((string) $this->request->getPost('password'), (string) $user['password']);
    }

    private function manifest(string $id): ?array
    {
        if (! preg_match('/^\d{8}-\d{6}-[a-f0-9]{6}$/', $id) || ! is_file($this->dir($id) . '/manifest.json')) {
            return null;
        }

        return json_decode((string) file_get_contents($this->dir($id) . '/manifest.json'), true) ?: null;
    }

    private function save(array $m): void
    {
        file_put_contents($this->dir($m['id']) . '/manifest.json', json_encode($m, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    /** The same runner `php spark migrate` uses: the App namespace, default group. */
    private function migrator(): \CodeIgniter\Database\MigrationRunner
    {
        return \Config\Services::migrations(null, null, false)->setNamespace(APP_NAMESPACE);
    }

    /** Migrations of app/Database/Migrations not run yet in this database: [uid => 'file name']. */
    private function pendingMigrations(): array
    {
        $runner = $this->migrator();
        $all    = $runner->findMigrations();
        foreach ($runner->getHistory('') as $h) {
            unset($all[$runner->getObjectUid($h)]);
        }

        return array_map(static fn ($m) => basename($m->path, '.php'), $all);
    }

    /** Equivalent of `php spark migrate`: ['ran' => names, 'error' => message|null, 'pending' => names still pending]. */
    private function runMigrations(): array
    {
        $error  = null;
        $before = [];
        try {
            $before = $this->pendingMigrations();
            $this->migrator()->latest();
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        }
        try {
            $after = $this->pendingMigrations();
        } catch (\Throwable $e) {
            $after = $before;
            $error ??= $e->getMessage();
        }

        return ['ran' => array_values(array_diff_key($before, $after)), 'error' => $error, 'pending' => array_values($after)];
    }

    /** Text for the notes of a deploy. */
    private static function migrationNotes(array $r): array
    {
        $notes = [];
        if ($r['ran']) {
            $notes[] = 'Migrations run (' . count($r['ran']) . '): ' . implode(', ', $r['ran']) . '.';
        } elseif ($r['error'] === null) {
            $notes[] = 'No migrations were pending.';
        }
        if ($r['error'] !== null) {
            $notes[] = 'Migrations failed: ' . $r['error'] . ($r['pending'] ? ' Still pending: ' . implode(', ', $r['pending']) . '.' : '');
        }

        return $notes;
    }

    /** Runs the pending migrations from the Deploy page (IONOS has no console) and keeps it in the history. */
    public function migrate()
    {
        if ($denied = $this->allowed()) {
            return $denied;
        }
        if (! $this->passwordOk()) {
            return redirect()->to('/deploy')->with('errors', ['Wrong password. No migration was run.']);
        }
        $r     = $this->runMigrations();
        $notes = self::migrationNotes($r);
        $id    = date('Ymd-His') . '-' . bin2hex(random_bytes(3));
        if (! @mkdir($this->dir($id), 0775, true)) {
            $notes[] = '(Not saved in the history: the app cannot write in writable/deploys.)';

            return $r['error'] === null ? redirect()->to('/deploy')->with('success', implode(' ', $notes)) : redirect()->to('/deploy')->with('errors', $notes);
        }
        $m = [
            'id' => $id, 'kind' => 'migrate', 'name' => 'Database migrations (spark migrate)',
            'status' => $r['error'] === null ? 'migrated' : 'migrate_failed',
            'uploaded_at' => date('Y-m-d H:i:s'), 'user' => (string) session('user_name'),
            'applied_at' => date('Y-m-d H:i:s'), 'applied_by' => (string) session('user_name'),
            'files' => [], 'refused' => [], 'sql' => [], 'migrations' => true,
            'migrations_ran' => $r['ran'], 'migration_error' => $r['error'], 'migrations_pending' => $r['pending'],
            'notes' => $notes,
        ];
        $this->save($m);

        return $r['error'] === null
            ? redirect()->to('/deploy/' . $id)->with('success', implode(' ', $notes))
            : redirect()->to('/deploy/' . $id)->with('errors', $notes);
    }

    /**
     * The ticked pending migrations are written in the migrations table without running them (their change is already
     * in the database, e.g. done with the SQL of the package), so they stop showing as pending. Kept in the history.
     */
    public function markDone()
    {
        if ($denied = $this->allowed()) {
            return $denied;
        }
        if (! $this->passwordOk()) {
            return redirect()->to('/deploy')->with('errors', ['Wrong password. Nothing was marked.']);
        }
        $ticked = array_map('strval', (array) $this->request->getPost('mark'));
        if (! $ticked) {
            return redirect()->to('/deploy')->with('errors', ['Tick the migrations to mark as done.']);
        }
        try {
            $runner  = $this->migrator();
            $pending = $this->pendingMigrations();
            $all     = $runner->findMigrations();
            $batch   = $runner->getLastBatch() + 1;
            $group   = (new \Config\Database())->defaultGroup;
            $db      = \Config\Database::connect();
            $marked  = [];
            foreach ($ticked as $uid) {
                if (! isset($pending[$uid], $all[$uid])) {
                    continue;   // not pending any more (or not a migration of the app)
                }
                $mig = $all[$uid];
                $db->table((new \Config\Migrations())->table)->insert([
                    'version' => $mig->version, 'class' => $mig->class, 'group' => $group,
                    'namespace' => $mig->namespace, 'time' => time(), 'batch' => $batch,
                ]);
                $marked[] = $pending[$uid];
            }
        } catch (\Throwable $e) {
            return redirect()->to('/deploy')->with('errors', ['Could not mark the migrations: ' . $e->getMessage()]);
        }
        if (! $marked) {
            return redirect()->to('/deploy')->with('errors', ['Those migrations are not pending any more.']);
        }
        $notes = ['Marked as done without running (' . count($marked) . '): ' . implode(', ', $marked) . '.'];
        $id    = date('Ymd-His') . '-' . bin2hex(random_bytes(3));
        if (@mkdir($this->dir($id), 0775, true)) {
            $this->save([
                'id' => $id, 'kind' => 'migrate', 'name' => 'Migrations marked as done',
                'status' => 'marked', 'uploaded_at' => date('Y-m-d H:i:s'), 'user' => (string) session('user_name'),
                'applied_at' => date('Y-m-d H:i:s'), 'applied_by' => (string) session('user_name'),
                'files' => [], 'refused' => [], 'sql' => [], 'migrations' => true,
                'migrations_marked' => $marked, 'notes' => $notes,
            ]);
        }

        return redirect()->to('/deploy')->with('success', implode(' ', $notes));
    }

    public function index()
    {
        if ($denied = $this->allowed()) {
            return $denied;
        }
        try {
            $pending      = $this->pendingMigrations();
            $pendingError = null;
        } catch (\Throwable $e) {
            $pending      = [];
            $pendingError = $e->getMessage();
        }
        $list = [];
        foreach (glob($this->dir() . '/*/manifest.json') ?: [] as $f) {
            if ($m = json_decode((string) file_get_contents($f), true)) {
                $list[] = $m;
            }
        }
        usort($list, static fn ($a, $b) => strcmp($b['id'], $a['id']));

        return view('deploy/index', [
            'active'   => 'deploy',
            'title'    => 'Deploy',
            'deploys'  => $list,
            'zipOk'    => class_exists(\ZipArchive::class),
            'writable' => ['app' => is_writable(APPPATH), 'public' => is_writable(FCPATH), 'writable/deploys' => is_dir($this->dir()) ? is_writable($this->dir()) : is_writable(WRITEPATH)],
            'maxMb'    => self::MAX_BYTES / 1048576,
            'phpMax'   => ini_get('upload_max_filesize'),
            'pending'  => $pending,   // uid => file name
            'pendingError' => $pendingError,
        ]);
    }

    /** Where a file of the package goes, or why it is refused. [path|null, reason|null] */
    public static function target(string $name): array
    {
        $p = str_replace('\\', '/', $name);
        if ($p === '' || str_ends_with($p, '/')) {
            return [null, null];   // folders
        }
        if (str_starts_with($p, '/') || preg_match('#^[a-z]:#i', $p) || in_array('..', explode('/', $p), true) || str_contains($p, "\0")) {
            return [null, 'unsafe path'];
        }
        // Packages come as <date-name>/app/..., <date-name>/public/...: the first folder is dropped.
        $parts = explode('/', $p);
        if (! in_array($parts[0], ['app', 'public'], true) && count($parts) > 1) {
            array_shift($parts);
        }
        $p    = implode('/', $parts);
        $base = strtolower(basename($p));
        if (! preg_match('#^(app|public)/#', $p)) {
            // LEEME.md and pictures of the package are not files of the app; anything else is listed as left out.
            return [null, preg_match('/\.(md|txt|png|jpe?g)$/i', $p) ? null : 'outside app/ and public/'];
        }
        if ($base === '.env' || $base === '.htaccess' || str_starts_with($base, '.')) {
            return [null, 'server file (.env / .htaccess / hidden)'];
        }
        if (str_starts_with($p, 'public/uploads/') || str_starts_with($p, 'writable/')) {
            return [null, 'uploads and writable are never replaced'];
        }
        if (in_array($p, self::BLOCKED, true)) {
            return [null, 'server configuration'];
        }
        if (! in_array(strtolower(pathinfo($p, PATHINFO_EXTENSION)), self::EXTENSIONS, true)) {
            return [null, 'file type not allowed'];
        }

        return [$p, null];
    }

    /** Step 1: the package is checked and kept aside; nothing of the app changes yet. */
    public function upload()
    {
        if ($denied = $this->allowed()) {
            return $denied;
        }
        if (! $this->passwordOk()) {
            return redirect()->to('/deploy')->with('errors', ['Wrong password. The package was not uploaded.']);
        }
        if (! class_exists(\ZipArchive::class)) {
            return redirect()->to('/deploy')->with('errors', ['This server has no ZipArchive (PHP zip extension). Ask the hosting to enable it, or keep using FTP.']);
        }
        $file = $this->request->getFile('package');
        if (! $file || ! $file->isValid()) {
            return redirect()->to('/deploy')->with('errors', ['The file did not arrive' . ($file ? ': ' . $file->getErrorString() : '') . ' (the server allows up to ' . ini_get('upload_max_filesize') . ').']);
        }
        if (strtolower($file->getClientExtension()) !== 'zip' || $file->getSize() > self::MAX_BYTES) {
            return redirect()->to('/deploy')->with('errors', ['Upload a .zip package of ' . (self::MAX_BYTES / 1048576) . ' MB or less.']);
        }
        $zip = new \ZipArchive();
        if ($zip->open($file->getTempName()) !== true) {
            return redirect()->to('/deploy')->with('errors', ['The file is not a valid zip.']);
        }

        $id  = date('Ymd-His') . '-' . bin2hex(random_bytes(3));
        $dir = $this->dir($id);
        if (! @mkdir($dir . '/files', 0775, true)) {
            return redirect()->to('/deploy')->with('errors', ['Cannot write in ' . $this->dir() . '. Give the writable/ folder write permission (775) by FTP.']);
        }
        $files = $refused = $sql = [];
        $total = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $st   = $zip->statIndex($i);
            $name = (string) $st['name'];
            $zip->getExternalAttributesIndex($i, $os, $attr);
            if ($os === \ZipArchive::OPSYS_UNIX && (($attr >> 16) & 0xF000) === 0xA000) {
                $refused[] = [$name, 'symbolic link'];
                continue;
            }
            $total += (int) $st['size'];
            if ($total > self::MAX_BYTES * 4) {
                $zip->close();
                $this->remove($dir);

                return redirect()->to('/deploy')->with('errors', ['The package is too big once unzipped.']);
            }
            if (preg_match('/\.sql$/i', $name) && ! str_contains($name, '..')) {
                $sql[] = ['name' => basename($name), 'body' => (string) $zip->getFromIndex($i)];
                continue;
            }
            [$path, $why] = self::target($name);
            if ($why !== null) {
                $refused[] = [$name, $why];
                continue;
            }
            if ($path === null) {
                continue;
            }
            $body = $zip->getFromIndex($i);
            if ($body === false) {
                $refused[] = [$name, 'could not be read'];
                continue;
            }
            $key = 'f' . count($files);
            file_put_contents($dir . '/files/' . $key, $body);
            $files[] = ['path' => $path, 'key' => $key, 'size' => strlen($body), 'exists' => is_file(ROOTPATH . $path), 'same' => is_file(ROOTPATH . $path) && md5_file(ROOTPATH . $path) === md5($body)];
        }
        $zip->close();
        if (! $files && ! $sql) {
            $this->remove($dir);

            return redirect()->to('/deploy')->with('errors', ['The package has no files for app/ or public/.' . ($refused ? ' Refused: ' . implode(', ', array_map(static fn ($r) => $r[0], $refused)) . '.' : '')]);
        }
        $m = [
            'id' => $id, 'name' => $file->getClientName(), 'status' => 'staged', 'uploaded_at' => date('Y-m-d H:i:s'),
            'user' => (string) session('user_name'), 'files' => $files, 'refused' => $refused, 'sql' => $sql,
            'migrations' => (bool) array_filter($files, static fn ($f) => str_starts_with($f['path'], 'app/Database/Migrations/')),
        ];
        $this->save($m);

        return redirect()->to('/deploy/' . $id)->with('success', "Package {$m['name']} uploaded and checked: " . count($files) . ' file' . (count($files) === 1 ? '' : 's') . ' to apply. Review the list and press Apply.');
    }

    public function show(string $id)
    {
        if ($denied = $this->allowed()) {
            return $denied;
        }
        $m = $this->manifest($id) ?? throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();

        try {
            $pending = array_values($this->pendingMigrations());
        } catch (\Throwable) {
            $pending = null;
        }

        return view('deploy/show', ['active' => 'deploy', 'title' => 'Deploy · ' . $m['name'], 'm' => $m, 'pending' => $pending]);
    }

    /** Step 2: the files are copied (the ones replaced backed up first), migrations run, SQL only if ticked. */
    public function apply(string $id)
    {
        if ($denied = $this->allowed()) {
            return $denied;
        }
        $m = $this->manifest($id) ?? throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        if ($m['status'] !== 'staged') {
            return redirect()->to('/deploy/' . $id)->with('errors', ['This package was already applied or discarded.']);
        }
        if (! $this->passwordOk()) {
            return redirect()->to('/deploy/' . $id)->with('errors', ['Wrong password. Nothing was changed.']);
        }
        // Every destination must be writable before anything is copied, so a deploy is never left half done.
        $cant = [];
        foreach ($m['files'] as $f) {
            $dest = ROOTPATH . $f['path'];
            $dir  = dirname($dest);
            while (! is_dir($dir) && $dir !== dirname($dir)) {
                $dir = dirname($dir);
            }
            if ((is_file($dest) && ! is_writable($dest)) || (! is_file($dest) && ! is_writable($dir))) {
                $cant[] = $f['path'];
            }
        }
        if ($cant) {
            return redirect()->to('/deploy/' . $id)->with('errors', ['The server does not let the app write these files: ' . implode(', ', array_slice($cant, 0, 8)) . (count($cant) > 8 ? '…' : '') . '. Give app/ and public/ write permission (775) by FTP, or upload them by FTP. Nothing was changed.']);
        }
        $dir  = $this->dir($id);
        $done = 0;
        foreach ($m['files'] as $k => $f) {
            $dest = ROOTPATH . $f['path'];
            if (is_file($dest)) {
                $bak = $dir . '/backup/' . $f['path'];
                @mkdir(dirname($bak), 0775, true);
                copy($dest, $bak);
                $m['files'][$k]['backup'] = true;
            } else {
                $m['files'][$k]['backup'] = false;   // new file: a rollback deletes it
                @mkdir(dirname($dest), 0775, true);
            }
            if (! copy($dir . '/files/' . $f['key'], $dest)) {
                $m['status'] = 'failed';
                $this->save($m);

                return redirect()->to('/deploy/' . $id)->with('errors', ["Copying {$f['path']} failed after {$done} file(s). Press Roll back to put the files back as they were."]);
            }
            $done++;
        }
        if (function_exists('opcache_reset')) {
            @opcache_reset();   // PHP picks up the new files now
        }
        $notes = [];
        if ($m['migrations']) {
            // Same as `php spark migrate`; which ones ran (or why not) stays in the history of this deploy.
            $r                       = $this->runMigrations();
            $m['migrations_ran']     = $r['ran'];
            $m['migration_error']    = $r['error'];
            $m['migrations_pending'] = $r['pending'];
            $notes                   = self::migrationNotes($r);
        }
        $run = array_map('intval', (array) $this->request->getPost('sql'));
        foreach ($m['sql'] as $i => $s) {
            if (! in_array($i, $run, true)) {
                continue;
            }
            try {
                $this->runSql($s['body']);
                $m['sql'][$i]['ran'] = date('Y-m-d H:i:s');
                $notes[] = "SQL {$s['name']} run.";
            } catch (\Throwable $e) {
                $notes[] = "SQL {$s['name']} failed: " . $e->getMessage();
            }
        }
        $m['status']     = 'applied';
        $m['applied_at'] = date('Y-m-d H:i:s');
        $m['applied_by'] = (string) session('user_name');
        $m['notes']      = $notes;
        $this->save($m);

        return redirect()->to('/deploy/' . $id)->with('success', "Deploy {$m['name']} applied: {$done} file" . ($done === 1 ? '' : 's') . ' copied. ' . implode(' ', $notes));
    }

    /** The files of a deploy go back as they were (new files are deleted). Database changes are not undone. */
    public function rollback(string $id)
    {
        if ($denied = $this->allowed()) {
            return $denied;
        }
        $m = $this->manifest($id) ?? throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        if (! in_array($m['status'], ['applied', 'failed'], true)) {
            return redirect()->to('/deploy/' . $id)->with('errors', ['Only an applied deploy can be rolled back.']);
        }
        if (! $this->passwordOk()) {
            return redirect()->to('/deploy/' . $id)->with('errors', ['Wrong password. Nothing was changed.']);
        }
        $n = 0;
        foreach ($m['files'] as $f) {
            if (! array_key_exists('backup', $f)) {
                continue;   // not copied (a failed deploy stopped before it)
            }
            $dest = ROOTPATH . $f['path'];
            if ($f['backup']) {
                $n += copy($this->dir($id) . '/backup/' . $f['path'], $dest) ? 1 : 0;
            } elseif (is_file($dest)) {
                $n += unlink($dest) ? 1 : 0;
            }
        }
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
        $m['status']         = 'rolled_back';
        $m['rolled_back_at'] = date('Y-m-d H:i:s');
        $m['rolled_back_by'] = (string) session('user_name');
        $this->save($m);

        return redirect()->to('/deploy/' . $id)->with('success', "Deploy {$m['name']} rolled back: {$n} file" . ($n === 1 ? '' : 's') . ' restored. Database changes (migrations, SQL) are not undone.');
    }

    /** A package uploaded but not applied is thrown away. */
    public function discard(string $id)
    {
        if ($denied = $this->allowed()) {
            return $denied;
        }
        $m = $this->manifest($id) ?? throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        if ($m['status'] !== 'staged') {
            return redirect()->to('/deploy/' . $id)->with('errors', ['Only a package not applied yet can be discarded.']);
        }
        $this->remove($this->dir($id));

        return redirect()->to('/deploy')->with('success', "Package {$m['name']} discarded.");
    }

    private function runSql(string $sql): void
    {
        $db   = \Config\Database::connect();
        $conn = $db->connID;
        if (! $conn instanceof \mysqli) {
            throw new \RuntimeException('SQL files only run on MySQL.');
        }
        if (! $conn->multi_query($sql)) {
            throw new \RuntimeException($conn->error);
        }
        do {
            if ($r = $conn->store_result()) {
                $r->free();
            }
            if ($conn->errno) {
                throw new \RuntimeException($conn->error);
            }
        } while ($conn->more_results() && $conn->next_result());
        if ($conn->errno) {
            throw new \RuntimeException($conn->error);
        }
    }

    private function remove(string $dir): void
    {
        if (! is_dir($dir) || ! str_starts_with(realpath($dir), realpath($this->dir()))) {
            return;
        }
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) {
            $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
        }
        rmdir($dir);
    }
}
