<?php

namespace App\Controllers;

use CodeIgniter\Controller;
use CodeIgniter\HTTP\CLIRequest;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

/**
 * BaseController provides a convenient place for loading components
 * and performing functions that are needed by all your controllers.
 *
 * Extend this class in any new controllers:
 * ```
 *     class Home extends BaseController
 * ```
 *
 * For security, be sure to declare any new methods as protected or private.
 */
abstract class BaseController extends Controller
{
    /**
     * Be sure to declare properties for any property fetch you initialized.
     * The creation of dynamic property is deprecated in PHP 8.2.
     */

    // protected $session;

    /**
     * @param CLIRequest|IncomingRequest $request
     *
     * @return void
     */
    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        // Load here all helpers you want to be available in your controllers that extend BaseController.
        // Caution: Do not put the this below the parent::initController() call below.
        $this->helpers = ['form', 'url', 'branding'];

        // Caution: Do not edit this line.
        parent::initController($request, $response, $logger);

        // Preload any models, libraries, etc, here.
        // $this->session = service('session');
    }

    /** Checks the admin code from Settings sent as "admin_code"; returns the error to show, or null when it is right. */
    protected function adminCodeError(): ?string
    {
        $hash = (string) (new \App\Models\SettingModel())->get('admin_code', '');
        if ($hash === '') {
            return 'No admin code is set yet. An admin has to set it in Settings first.';
        }
        $tries = (array) (session('admin_code_tries') ?? []);
        $tries = array_values(array_filter($tries, static fn ($t) => $t > time() - 300));
        if (count($tries) >= 5) {
            return 'Too many wrong codes. Wait a few minutes and try again.';
        }
        if (! password_verify((string) $this->request->getPost('admin_code'), $hash)) {
            $tries[] = time();
            session()->set('admin_code_tries', $tries);

            return 'The admin code is not correct.';
        }
        session()->remove('admin_code_tries');

        return null;
    }

    /** The client a dealer user is linked to (their quotes, orders and prices), or null for every other role. */
    protected function dealerClient(): ?array
    {
        if (session('user_role') !== 'dealer') {
            return null;
        }
        static $client = false;
        if ($client === false) {
            $user   = (new \App\Models\UserModel())->select('client_id')->find((int) session('user_id'));
            $client = ! empty($user['client_id']) ? (new \App\Models\ClientModel())->find((int) $user['client_id']) : null;
        }

        return $client;
    }

    /** True when the signed-in dealer may not see this quote/client (another client's, or no client linked). */
    protected function notDealersClient($clientId): bool
    {
        if (session('user_role') !== 'dealer') {
            return false;
        }
        $client = $this->dealerClient();

        return ! $client || (int) $clientId !== (int) $client['id'];
    }
}
