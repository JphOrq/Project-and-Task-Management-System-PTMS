<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('/', 'Home::index');
$routes->setAutoRoute(false);
$routes->get('register', 'AuthController::registerForm');
$routes->post('register', 'AuthController::register');
$routes->get('login', 'AuthController::loginForm');
$routes->post('login', 'AuthController::login');
$routes->get('verify-otp', 'AuthController::otpForm');
$routes->post('verify-otp', 'AuthController::verifyOtp');
$routes->post('resend-otp', 'AuthController::resendOtp');
$routes->get('forgot-password', 'AuthController::forgotForm');
$routes->post('forgot-password', 'AuthController::forgot');
$routes->get('reset-password', 'AuthController::resetForm');
$routes->post('reset-password', 'AuthController::reset');

$routes->group('', ['filter' => 'account'], static function (RouteCollection $routes): void {
    $routes->post('logout', 'AuthController::logout');
    $routes->get('profile', 'Profile::index');
    $routes->get('profile/password', 'Profile::password');
    $routes->get('profile/photo', 'Profile::photo');
    $routes->post('profile/photo', 'Profile::updatePhoto');
    $routes->post('profile/email', 'Profile::updateEmail');
    $routes->post('profile/password', 'Profile::updatePassword');
    $routes->get('documents/(:num)', 'Documents::download/$1');
    $routes->get('dashboard', 'Home::dashboard');
    $routes->get('projects', 'Projects::index');
    $routes->get('projects/new', 'Projects::new');
    $routes->post('projects', 'Projects::create');
    $routes->get('projects/(:num)', 'Projects::show/$1');
    $routes->get('projects/(:num)/edit', 'Projects::edit/$1');
    $routes->post('projects/(:num)/update', 'Projects::update/$1');
    $routes->post('projects/(:num)/delete', 'Projects::delete/$1');
    $routes->get('projects/(:num)/tasks/new', 'Tasks::new/$1');
    $routes->post('projects/(:num)/tasks', 'Tasks::create/$1');
    $routes->get('tasks', 'Tasks::index');
    $routes->get('tasks/(:num)', 'Tasks::show/$1');
    $routes->get('tasks/(:num)/updates', 'Tasks::updates/$1');
    $routes->get('tasks/(:num)/edit', 'Tasks::edit/$1');
    $routes->post('tasks/(:num)/update', 'Tasks::update/$1');
    $routes->post('tasks/(:num)/status', 'Tasks::status/$1');
    $routes->post('tasks/(:num)/delete', 'Tasks::delete/$1');
    $routes->get('reports/tasks/pdf', 'Reports::pdf');
    $routes->get('reports/tasks/excel', 'Reports::excel');
});

$routes->group('admin', ['filter' => 'account:admin'], static function (RouteCollection $routes): void {
    $routes->get('reminders/today', 'TodayReminders::index');
    $routes->post('reminders/today/(:num)', 'TodayReminders::send/$1');
    $routes->get('activity', 'Admin::activity');
    $routes->get('users', 'Admin::users');
    $routes->get('users/(:num)/photo', 'Admin::userPhoto/$1');
    $routes->get('users/(:num)/edit', 'Admin::editUser/$1');
    $routes->post('users/(:num)/update', 'Admin::updateUser/$1');
    $routes->get('users/(:num)/delete', 'Admin::confirmDeleteUser/$1');
    $routes->post('users/(:num)/delete', 'Admin::deleteUser/$1');
    $routes->post('users/(:num)/role', 'Admin::role/$1');
    $routes->post('users/(:num)/status', 'Admin::status/$1');
});
