<?php
require_once __DIR__ . '/autoloader.php';
require_once __DIR__ . '/routing.php';

$path = explode('?', $_SERVER['REQUEST_URI'], 2)[0];
if (BASIS_URL !== '' && ($path === BASIS_URL || strpos($path, BASIS_URL . '/') === 0)) {
    $path = substr($path, strlen(BASIS_URL));
}
$path = '/' . trim($path, '/');

if ($path === '/') {
    require BASIS_DIR . '/Templates/startPage.tmpl.php';
    return;
}

$route = matchRoute($path);
if ($route === null) {
    http_response_code(404);
    echo '<h2>Seite nicht gefunden.</h2>';
    return;
}

if (!(new \MVC\Authentication())->isValid($path)) {
    (new \Login\LoginController())->loginForm($path);
    return;
}

[$target, $arguments] = $route;
[$namespace, $controller, $method] = explode(':', $target);
$class = $namespace . '\\' . $controller;
(new $class())->$method(...$arguments);
