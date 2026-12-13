<?php
/**
 * Plugin Name: REST API application passwords
 * Description: Lets application passwords work on /wp-json/ requests even when another plugin
 *              looks up the current user early (e.g. LiteSpeed Cache). Used by the
 *              powerdata-marketing publisher. Source of truth: the powerdatainc repo,
 *              public_html/wp-content/mu-plugins/ (powerdata-marketing record 0027; requirements
 *              in powerdata-marketing docs/WORDPRESS-SETUP.md).
 *
 * Install: the powerdatainc deploy workflows copy this file to wp-content/mu-plugins/ on
 * production and staging. Must-use plugins load before all other plugins and can't be
 * deactivated from the dashboard.
 *
 * Why: WordPress only tries an application password once it knows the request is an API
 * request (REST_REQUEST), which it learns late. If a plugin asks for the current user
 * earlier, WordPress answers "nobody" and never checks the password, so every REST login
 * fails with rest_not_logged_in. This filter marks /wp-json/ and ?rest_route= requests as
 * API requests from the start. It doesn't change anything for visitors or for normal
 * dashboard logins.
 */
add_filter('application_password_is_api_request', function ($is_api_request) {
    if ($is_api_request) {
        return true;
    }
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
    return str_starts_with($path, '/wp-json/') || isset($_GET['rest_route']);
});
