<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Aláírással védett végpontok: /wp-json/felfedezok-hid/v1/…
 * Bejelentkezett WordPress-felhasználó sem éri el őket aláírás nélkül.
 *
 * Olvasás (mindig él): status, products, orders, participants, customers, mailster/…
 * Írás (csak a megfelelő funkció bekapcsolásával, lásd FZHID_Writer): products (POST), stock, links.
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
        $read = [
            '/status'                   => static function () { return FZHID_Exporter::status(); },
            '/products'                 => static function ($r) { return FZHID_Exporter::products($r->get_query_params()); },
            '/products/(?P<id>\d+)/full' => static function ($r) { return FZHID_Exporter::product_full($r['id']); },
            '/orders'                   => static function ($r) { return FZHID_Exporter::orders($r->get_query_params()); },
            '/coupon-orders'            => static function () { return FZHID_Exporter::coupon_orders(); },
            '/participants'             => static function ($r) { return FZHID_Exporter::participants($r->get_query_params()); },
            '/customers'                => static function ($r) { return FZHID_Exporter::customers($r->get_query_params()); },
            '/mailster/lists'           => static function () { return FZHID_Exporter::mailster_lists(); },
            '/mailster/subscribers'     => static function ($r) { return FZHID_Exporter::mailster_subscribers($r->get_query_params()); },
            '/mailster/campaigns'       => static function ($r) { return FZHID_Exporter::mailster_campaigns($r->get_query_params()); },
        ];

        $write = [
            '/products' => static function ($r) { return FZHID_Writer::upsert_product((array) $r->get_json_params()); },
            '/stock'    => static function ($r) { return FZHID_Writer::set_stock((array) $r->get_json_params()); },
            '/links'    => static function ($r) { return FZHID_Writer::set_link((array) $r->get_json_params()); },
        ];

        foreach ([WP_REST_Server::READABLE => $read, WP_REST_Server::CREATABLE => $write] as $methods => $routes) {
            foreach ($routes as $route => $callback) {
                register_rest_route(self::NS, $route, [
                    'methods'             => $methods,
                    'callback'            => static function (WP_REST_Request $request) use ($callback) {
                        $response = rest_ensure_response($callback($request));
                        if (! is_wp_error($response)) {
                            $response->header('Cache-Control', 'no-store');
                        }

                        return $response;
                    },
                    'permission_callback' => [FZHID_Signature::class, 'verify_request'],
                ]);
            }
        }
    }
}
