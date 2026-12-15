<?php

use App\Controllers\Dashboard;
use CodeIgniter\Router\RouteCollection;

/**
 * @var RouteCollection $routes
 */
$routes->get('/', static fn () => redirect()->to('/dashboard'));

// Authentication
$routes->get('login', 'Auth::login');
$routes->post('login', 'Auth::attempt');
$routes->get('logout', 'Auth::logout');

// Public: the customer signs from the link in their email (the token in the URL is the only credential)
$routes->get('sign/(:segment)', 'Sign::show/$1');
$routes->post('sign/(:segment)', 'Sign::submit/$1');

// API for other systems (HTTP Basic auth with a client/dealer account; see Controllers/Api.php)
$routes->group('api/v1', static function ($routes) {
    $routes->get('glass', 'Api::glass');
    $routes->post('orders', 'Api::create');
    $routes->get('orders/(:segment)', 'Api::show/$1');
    $routes->get('racks/(:segment)', 'Api::rack/$1');
});

// Admin panel (requires login)
$routes->group('', ['filter' => 'auth'], static function ($routes) {
    $routes->get('dashboard', 'Dashboard::home');

    foreach (Dashboard::MENU as $slug => [$title, $icon, $path]) {
        if (in_array($slug, ['home', 'glass', 'sheets', 'clients', 'users', 'settings', 'quotes', 'new-quote', 'orders', 'process', 'factory', 'racks', 'deliveries', 'remnants', 'move-order', 'reports', 'accounting', 'suppliers', 'products', 'logs'], true)) {
            continue;
        }
        $routes->get($path, 'Dashboard::section/' . $slug);
    }

    $routes->group('glass', static function ($routes) {
        $routes->get('/', 'Glass::index');
        $routes->post('/', 'Glass::create');
        $routes->post('(:num)', 'Glass::update/$1');
        $routes->post('(:num)/delete', 'Glass::delete/$1');
    });

    $routes->group('sheets', static function ($routes) {
        $routes->get('/', 'Sheets::index');
        $routes->post('/', 'Sheets::create');
        $routes->post('(:num)', 'Sheets::update/$1');
        $routes->post('(:num)/delete', 'Sheets::delete/$1');
    });

    $routes->get('reports', 'Reports::index');
    $routes->get('reports/sheet-sizes', 'SheetSizes::index');
    // Best sheet size of one quote / order (button in the Quotes and Orders lists and screens)
    $routes->get('quotes/(:num)/sheet-sizes', 'SheetSizes::quote/$1');
    $routes->get('orders/(:num)/sheet-sizes', 'SheetSizes::order/$1');

    // System log (admins only). The address is /system-log: on hostings like IONOS /logs is a real folder of the server.
    $routes->get('system-log', 'Logs::index');
    $routes->get('system-log/po', 'Logs::po');                  // PO tracking: every change of each PO, quote to delivery
    $routes->get('system-log/po/(:num)', 'Logs::poTimeline/$1');
    $routes->addRedirect('logs', 'system-log');

    // Contabilidad: QuickBooks Online (one way, Glass Trust → QuickBooks)
    $routes->get('accounting', 'Accounting::index');
    $routes->post('accounting/keys', 'Accounting::saveKeys');
    $routes->get('accounting/connect', 'Accounting::connect');
    $routes->get('accounting/callback', 'Accounting::callback');
    $routes->post('accounting/disconnect', 'Accounting::disconnect');
    $routes->post('accounting/orders/(:num)/send', 'Accounting::send/$1');
    $routes->get('accounting/export/customers', 'Accounting::exportCustomers');
    $routes->get('accounting/export/invoices', 'Accounting::exportInvoices');

    $routes->get('move-order', 'MoveOrder::index');
    $routes->post('move-order/(:num)', 'MoveOrder::save/$1');
    // The glass label (same as Factory Point), printed from Move order: under move-order/ so Move order access is enough.
    $routes->get('move-order/glass/(:num)/label', 'FactoryPoint::label/$1');

    $routes->group('remnants', static function ($routes) {
        $routes->get('/', 'Remnants::index');
        $routes->post('/', 'Remnants::create');
        $routes->post('(:num)', 'Remnants::update/$1');
        $routes->post('(:num)/used', 'Remnants::toggleUsed/$1');
        $routes->get('(:num)/label', 'Remnants::label/$1');
        $routes->get('broken-report', 'Remnants::brokenReport');
        $routes->get('broken-remnants', 'Remnants::brokenRemnants');
        $routes->post('(:num)/delete', 'Remnants::delete/$1');
    });

    $routes->group('quotes', static function ($routes) {
        $routes->get('/', 'Quotes::index');
        $routes->get('new', 'Quotes::new');
        $routes->get('check-po', 'Quotes::checkPo');
        $routes->post('/', 'Quotes::create');
        $routes->get('(:num)/edit', 'Quotes::edit/$1');
        $routes->get('(:num)/print', 'Quotes::printQuote/$1');
        $routes->get('(:num)/cutlist', 'Quotes::cutList/$1');
        $routes->get('(:num)/acknowledgement', 'Quotes::acknowledgement/$1');
        $routes->post('(:num)/acknowledgement', 'Quotes::sendAcknowledgement/$1');
        $routes->get('(:num)/order-state', 'Quotes::orderState/$1');
        $routes->get('(:num)/signature', 'Quotes::signatureImage/$1');
        $routes->post('(:num)/sign', 'Quotes::saveSignature/$1');
        $routes->post('(:num)/acceptance', 'Quotes::saveAcceptance/$1');
        $routes->post('(:num)/sign-request', 'Quotes::requestSignature/$1');
        $routes->post('(:num)/order', 'Quotes::toOrder/$1');
        $routes->post('(:num)/files', 'Quotes::attachFiles/$1');
        $routes->get('files/(:num)', 'Quotes::file/$1');
        $routes->post('files/(:num)/delete', 'Quotes::deleteFile/$1');
        $routes->post('(:num)/email', 'Quotes::sendEmail/$1');
        $routes->post('(:num)', 'Quotes::update/$1');
        $routes->post('(:num)/delete', 'Quotes::delete/$1');
    });

    $routes->get('orders', 'Orders::index');
    $routes->get('process-orders', 'ProcessOrders::index');
    $routes->get('racks', 'Racks::index');
    $routes->post('racks', 'Racks::create');
    $routes->post('racks/(:num)', 'Racks::update/$1');
    $routes->post('racks/(:num)/delete', 'Racks::delete/$1');
    $routes->post('racks/(:num)/empty', 'Racks::empty/$1');
    $routes->get('racks/(:num)/label', 'Racks::label/$1');
    $routes->get('factory-point', 'FactoryPoint::index');
    $routes->post('factory-point/glass/(:num)/cut', 'FactoryPoint::cut/$1');
    $routes->post('factory-point/racks/(:num)/empty', 'FactoryPoint::emptyRack/$1');
    $routes->post('factory-point/racks/(:num)/deliver', 'FactoryPoint::deliverRack/$1');
    $routes->post('factory-point/undo-load', 'FactoryPoint::undoLoad');
    $routes->post('factory-point/deliver-glass', 'FactoryPoint::deliverGlass');
    $routes->post('factory-point/glass/(:num)/uncut', 'FactoryPoint::uncut/$1');
    $routes->post('factory-point/glass/(:num)/rack', 'FactoryPoint::rack/$1');
    $routes->post('factory-point/glass/(:num)/unrack', 'FactoryPoint::unrack/$1');
    $routes->get('factory-point/glass/(:num)/label', 'FactoryPoint::label/$1');
    $routes->get('factory-point/remnant/(:num)/label', 'FactoryPoint::remnantLabel/$1');
    $routes->get('factory-point/racks/(:num)/label', 'FactoryPoint::rackLabel/$1');
    $routes->get('factory-point/box/(:num)/find', 'FactoryPoint::findBySize/$1');
    $routes->get('factory-point/box/(:num)/xopt', 'FactoryPoint::boxXopt/$1');
    $routes->get('factory-point/box/(:num)/glass', 'FactoryPoint::boxGlass/$1');
    $routes->get('factory-point/boxes', 'FactoryPoint::boxes');
    $routes->post('factory-point/racks/new', 'FactoryPoint::newRack');
    $routes->post('factory-point/remnant/(:num)/broke', 'FactoryPoint::remnantBroke/$1');
    $routes->post('factory-point/remnant/(:num)/resize', 'FactoryPoint::remnantResize/$1');
    $routes->post('factory-point/remnant/(:num)/delete', 'FactoryPoint::remnantDelete/$1');
    $routes->get('process-orders/organize', 'ProcessOrders::organize');
    $routes->get('process-orders/replace', 'ProcessOrders::replaceFind');
    $routes->post('process-orders/replace', 'ProcessOrders::replace');
    $routes->post('process-orders/(:num)/production', 'ProcessOrders::production/$1');
    $routes->get('process-orders/boxes/(:num)/dat', 'ProcessOrders::boxDat/$1');
    $routes->get('process-orders/boxes/(:num)/xopt', 'ProcessOrders::boxXopt/$1');
    $routes->post('process-orders/boxes/(:num)/close', 'ProcessOrders::closeBox/$1');
    $routes->post('process-orders/boxes/(:num)/delete', 'ProcessOrders::deleteBox/$1');
    $routes->post('process-orders/boxes/(:num)/merge', 'ProcessOrders::mergeBox/$1');
    $routes->post('process-orders/boxes/(:num)/split', 'ProcessOrders::splitBox/$1');
    $routes->post('process-orders/boxes/(:num)/rush-box', 'ProcessOrders::rushBox/$1');
    $routes->post('process-orders/boxes/(:num)/regular-box', 'ProcessOrders::regularBox/$1');
    $routes->post('process-orders/boxes/(:num)/priority', 'ProcessOrders::priority/$1');
    $routes->post('process-orders/boxes/(:num)/note', 'ProcessOrders::boxNote/$1');
    $routes->post('process-orders/boxes/(:num)/new-box', 'ProcessOrders::linesToNewBox/$1');
    $routes->get('process-orders/boxes/(:num)/print', 'ProcessOrders::boxPrint/$1');
    $routes->get('process-orders/boxes/(:num)/use-remnants', 'ProcessOrders::useRemnants/$1');
    $routes->post('process-orders/boxes/(:num)/optimizer', 'ProcessOrders::sendOptimizer/$1');
    $routes->post('process-orders/boxes/(:num)/exported', 'ProcessOrders::exported/$1');
    $routes->get('process-orders/boxes/(:num)/sheets', 'ProcessOrders::boxSheets/$1');
    $routes->post('process-orders/boxes/(:num)/unproduce', 'ProcessOrders::unproduce/$1');
    $routes->get('organize-deliveries', 'Deliveries::index');
    $routes->get('organize-deliveries/sheet', 'Deliveries::sheet');
    $routes->post('organize-deliveries/printed', 'Deliveries::printed');
    $routes->post('orders/import-xopt', 'Orders::importXopt');
    $routes->get('orders/(:num)/xopt', 'Orders::exportXopt/$1');
    $routes->get('orders/(:num)', 'Orders::edit/$1');
    $routes->post('orders/(:num)', 'Orders::update/$1');
    $routes->post('orders/(:num)/to-quote', 'Orders::toQuote/$1');
    $routes->get('orders/(:num)/delivery', 'Orders::delivery/$1');
    $routes->get('orders/files/(:num)', 'Quotes::file/$1');   // files attached when the quote was passed to order

    $routes->group('clients', static function ($routes) {
        $routes->get('/', 'Clients::index');
        $routes->post('/', 'Clients::create');
        $routes->post('(:num)', 'Clients::update/$1');
        $routes->get('(:num)/prices', 'Clients::prices/$1');
        $routes->get('(:num)/prices/print', 'Clients::printPrices/$1');
        $routes->post('(:num)/prices', 'Clients::savePrices/$1');
        $routes->post('(:num)/prices/email', 'Clients::emailPrices/$1');
        $routes->get('(:num)/reprice', 'Clients::reprice/$1');
        $routes->post('(:num)/reprice', 'Clients::applyReprice/$1');
        $routes->post('(:num)/delete', 'Clients::delete/$1');
    });

    // Proveedores: suppliers, their products and purchase orders (SPO-0001…) sent by email
    $routes->group('suppliers', static function ($routes) {
        $routes->get('/', 'Suppliers::index');
        $routes->post('/', 'Suppliers::create');
        $routes->post('(:num)', 'Suppliers::update/$1');
        $routes->post('(:num)/delete', 'Suppliers::delete/$1');
        $routes->get('(:num)/products', 'Suppliers::products/$1');
        $routes->post('(:num)/products', 'Suppliers::saveProducts/$1');
        $routes->post('orders', 'Suppliers::createOrder');
        $routes->get('orders/files/(:num)', 'Suppliers::file/$1');
        $routes->get('orders/(:num)', 'Suppliers::order/$1');
        $routes->get('orders/(:num)/print', 'Suppliers::printOrder/$1');
        $routes->post('orders/(:num)', 'Suppliers::updateOrder/$1');
        $routes->post('orders/(:num)/email', 'Suppliers::emailOrder/$1');
        $routes->post('orders/(:num)/files', 'Suppliers::attachFiles/$1');
        $routes->get('orders/(:num)/receive', 'Suppliers::receiveCheck/$1');
        $routes->post('orders/(:num)/receive', 'Suppliers::receive/$1');
        $routes->post('orders/(:num)/delete', 'Suppliers::deleteOrder/$1');
    });

    // Products: daily-use supplier items with a Code; received purchase orders add to their stock
    $routes->group('products', static function ($routes) {
        $routes->get('/', 'Products::index');
        $routes->post('/', 'Products::create');
        $routes->post('(:num)', 'Products::update/$1');
        $routes->post('(:num)/delete', 'Products::delete/$1');
    });

    $routes->group('users', static function ($routes) {
        $routes->get('/', 'Users::index');
        $routes->post('/', 'Users::create');
        $routes->post('(:num)', 'Users::update/$1');
        $routes->post('(:num)/delete', 'Users::delete/$1');
        $routes->get('(:num)/badge', 'Users::badge/$1');
        $routes->get('badges', 'Users::badge');
        $routes->get('(:num)/info', 'Users::info/$1');
        $routes->get('(:num)/api', 'Users::api/$1');
    });

    $routes->get('notifications/(:num)', 'Notifications::open/$1');
    $routes->post('notifications/read-all', 'Notifications::readAll');
    $routes->post('notifications/(:num)/dismiss', 'Notifications::dismiss/$1');
    $routes->post('notifications/clear', 'Notifications::clear');
    $routes->get('notifications/poll', 'Notifications::poll');

    $routes->post('account/password', 'Account::password');
    $routes->get('search', 'Search::index');

    // Deploy: update packages uploaded from the app (original admin only; see Controllers/Deploy.php)
    $routes->get('deploy', 'Deploy::index');
    $routes->post('deploy/upload', 'Deploy::upload');
    $routes->post('deploy/migrate/mark-done', 'Deploy::markDone');   // pending ones already in the database: recorded without running
    $routes->post('deploy/migrate', 'Deploy::migrate');   // pending migrations, like `php spark migrate` (IONOS has no console)
    $routes->get('deploy/(:segment)', 'Deploy::show/$1');
    $routes->post('deploy/(:segment)/apply', 'Deploy::apply/$1');
    $routes->post('deploy/(:segment)/rollback', 'Deploy::rollback/$1');
    $routes->post('deploy/(:segment)/discard', 'Deploy::discard/$1');
    $routes->get('settings', 'Settings::index');
    $routes->post('settings', 'Settings::save');
    $routes->post('settings/optimizer', 'Settings::saveOptimizer');
    $routes->get('settings/optimizer/print', 'Settings::printOptimizer');
    $routes->post('settings/lead-times', 'Settings::saveLeadTimes');
    $routes->post('settings/labels', 'Settings::saveLabels');
    $routes->get('settings/labels/test/(:segment)', 'Settings::testLabel/$1');
    $routes->post('settings/mail', 'Settings::saveMail');
    $routes->post('settings/mail/test', 'Settings::testMail');
    $routes->post('settings/reset/(:segment)', 'Settings::reset/$1');
});
