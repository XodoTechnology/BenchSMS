<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */

// Liveness
$routes->get('healthz', 'Api\Health::index');

// ---------------------------------------------------------------------
// Client API (TechBench, scripts, other apps) -- API key auth.
// Accepts both the "generic" JSON shape {to, from, body} and the
// Twilio form shape (To, From, Body, MediaUrlN) so either provider
// setting in TechBench can point here untouched.
// ---------------------------------------------------------------------
$routes->group('api/v1', ['filter' => 'apikey', 'namespace' => 'App\Controllers\Api'], function ($routes) {
    $routes->post('messages', 'Messages::create');
    $routes->get('messages', 'Messages::index');
    $routes->get('messages/(:segment)', 'Messages::show/$1');
    $routes->get('status', 'Messages::status');
});

// Twilio-compatible surface -- same handler as POST /api/v1/messages.
$routes->post('2010-04-01/Accounts/(:segment)/Messages.json', 'Api\Messages::create', ['filter' => 'apikey']);

// ---------------------------------------------------------------------
// Device API (the Android app) -- pairing code first, device token after.
// ---------------------------------------------------------------------
$routes->group('api/v1/device', ['namespace' => 'App\Controllers\Api'], function ($routes) {
    $routes->post('pair', 'Device::pair');
    $routes->post('heartbeat', 'Device::heartbeat', ['filter' => 'deviceauth']);
    $routes->get('outbox', 'Device::outbox', ['filter' => 'deviceauth']);
    $routes->post('messages/(:num)/result', 'Device::result/$1', ['filter' => 'deviceauth']);
    $routes->post('messages/(:num)/requeue', 'Device::requeue/$1', ['filter' => 'deviceauth']);
    $routes->post('report-sent-sms', 'Device::reportSentSms', ['filter' => 'deviceauth']);
    $routes->post('call', 'Device::call', ['filter' => 'deviceauth']);
    $routes->post('inbound', 'Device::inbound', ['filter' => 'deviceauth']);
    $routes->get('attachment/(:num)', 'Device::attachment/$1', ['filter' => 'deviceauth']);
});

// Public media fetch -- token-signed URLs are what we hand to webhooks.
$routes->get('media/(:num)/(:segment)', 'Api\Media::show/$1/$2');

// ---------------------------------------------------------------------
// Admin UI (session)
// ---------------------------------------------------------------------
$routes->get('login', 'Admin\Auth::loginForm');
$routes->post('login', 'Admin\Auth::login');
$routes->get('logout', 'Admin\Auth::logout');

$routes->group('', ['filter' => 'adminauth', 'namespace' => 'App\Controllers\Admin'], function ($routes) {
    $routes->get('/', 'Dashboard::index');
    $routes->get('messages', 'Dashboard::messages');
    $routes->get('send', 'Dashboard::sendForm');
    $routes->post('send', 'Dashboard::send');
    $routes->get('media/(:num)', 'Dashboard::media/$1');

    $routes->get('settings', 'Settings::index');
    $routes->post('pairing/new', 'Settings::newPairing');
    $routes->post('devices/(:num)/toggle', 'Settings::toggleDevice/$1');
    $routes->post('devices/(:num)/delete', 'Settings::deleteDevice/$1');
    $routes->post('keys/new', 'Settings::newKey');
    $routes->post('keys/(:num)/delete', 'Settings::deleteKey/$1');
    $routes->post('webhooks/new', 'Settings::newWebhook');
    $routes->post('webhooks/(:num)/toggle', 'Settings::toggleWebhook/$1');
    $routes->post('webhooks/(:num)/delete', 'Settings::deleteWebhook/$1');
    $routes->post('webhooks/(:num)/test', 'Settings::testWebhook/$1');
    $routes->post('password', 'Settings::password');
});
