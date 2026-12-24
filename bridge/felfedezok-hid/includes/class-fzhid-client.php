<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Aláírt kérés a köztes rendszernek (helyek lekérdezése, fordításra küldés).
 * Sosem dob kivételt: a hívó az „ok” mezőből tudja, sikerült-e – így a pénztár akkor is továbbmegy, ha nincs kapcsolat.
 */
class FZHID_Client
{
    /**
     * @return array{ok: bool, code: int, data: ?array, error: string}
     */
    public static function post($path, array $payload, $timeout = 3)
    {
        $endpoint = FZHID_Settings::get('endpoint');
        $secret = FZHID_Settings::get('secret');
        if (! $endpoint || ! $secret) {
            return ['ok' => false, 'code' => 0, 'data' => null, 'error' => 'Nincs megadva a köztes rendszer címe vagy a titkos kulcs.'];
        }

        $body = wp_json_encode($payload);
        $timestamp = time();

        $response = wp_remote_post($endpoint . $path, [
            'timeout' => $timeout,
            'headers' => [
                'Content-Type'    => 'application/json',
                'Accept'          => 'application/json',
                'X-Hid-Site'      => FZHID_Settings::site(),
                'X-Hid-Timestamp' => (string) $timestamp,
                'X-Hid-Signature' => FZHID_Signature::sign('POST', $path, [], $timestamp, $body, $secret),
            ],
            'body'    => $body,
        ]);

        if (is_wp_error($response)) {
            return ['ok' => false, 'code' => 0, 'data' => null, 'error' => $response->get_error_message()];
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $data = json_decode((string) wp_remote_retrieve_body($response), true);
        $data = is_array($data) ? $data : null;

        if ($code < 200 || $code >= 300 || $data === null) {
            $message = is_array($data) && ! empty($data['error']) && is_string($data['error'])
                ? $data['error']
                : 'HTTP ' . $code . ' ' . substr(wp_strip_all_tags((string) wp_remote_retrieve_body($response)), 0, 160);

            return ['ok' => false, 'code' => $code, 'data' => $data, 'error' => trim($message)];
        }

        return ['ok' => true, 'code' => $code, 'data' => $data, 'error' => ''];
    }
}
