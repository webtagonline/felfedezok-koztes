<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Csak olvasható, aláírással védett végpontok: /wp-json/felfedezok-hid/v1/…
 * Bejelentkezett WordPress-felhasználó sem éri el őket aláírás nélkül.
 */
class FZHID_Rest
{
    const NS = 'felfedezok-hid/v1';

    public static function boot()
    {
        add_action('rest_api_init', [__CLASS__, 'routes']);
    }

    public static function routes()
    {
        $routes = [
            '/status'               => static function () { return FZHID_Exporter::status(); },
            '/products'             => static function ($r) { return FZHID_Exporter::products($r->get_query_params()); },
            '/orders'               => static function ($r) { return FZHID_Exporter::orders($r->get_query_params()); },
            '/participants'         => static function ($r) { return FZHID_Exporter::participants($r->get_query_params()); },
            '/customers'            => static function ($r) { return FZHID_Exporter::customers($r->get_query_params()); },
            '/mailster/lists'       => static function () { return FZHID_Exporter::mailster_lists(); },
            '/mailster/subscribers' => static function ($r) { return FZHID_Exporter::mailster_subscribers($r->get_query_params()); },
            '/mailster/campaigns'   => static function ($r) { return FZHID_Exporter::mailster_campaigns($r->get_query_params()); },
        ];

        foreach ($routes as $route => $callback) {
            register_rest_route(self::NS, $route, [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => static function (WP_REST_Request $request) use ($callback) {
                    $response = rest_ensure_response($callback($request));
                    $response->header('Cache-Control', 'no-store');

                    return $response;
                },
                'permission_callback' => [FZHID_Signature::class, 'verify_request'],
            ]);
        }
    }
}
