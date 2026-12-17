<?php

namespace App\core;


class Router {
    public function dispatch() {
        $url = $_GET['url'] ?? 'home/index';
        $url = explode('/', filter_var(rtrim($url, '/'), FILTER_SANITIZE_URL));

        if ($url[0] === '.well-known') {
            $this->discover(implode('/', array_slice($url, 1)));
            return;
        }

        $controller = ucfirst($url[0]) . 'Controller';
        $method = $url[1] ?? 'index';
        $params = array_slice($url, 2);

        App::loadController($controller, $method, $params);

    }

    /**
     * OAuth discovery. Its addresses are fixed by RFC 8414 and RFC 9728: the
     * site's base path comes after the well-known name, not before it.
     */
    private function discover(string $path) {
        $base = \App\Core\Env::get('APP_BASE_URL', '');
        if (in_array($path, ['oauth-authorization-server', 'openid-configuration', 'oauth-authorization-server' . $base, 'openid-configuration' . $base], true)) {
            App::loadController('OauthController', 'metadata');
        } elseif (in_array($path, ['oauth-protected-resource', 'oauth-protected-resource' . $base, 'oauth-protected-resource' . $base . '/mcp'], true)) {
            App::loadController('OauthController', 'resource');
        } else {
            App::notFound();
        }
    }
}
