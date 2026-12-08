<?php

namespace CbFrozenDelivery\WooCommerce;

use CbFrozenDelivery\Domain\PostcodeCheck;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * POST /wp-json/cb-frozen-delivery/v1/postcode-check (contract: openapi.yaml).
 *
 * Tells the visitor whether frozen products are delivered to their postcode and
 * saves it as their shipping postcode, so cart and checkout start with it.
 * It is saved in the WooCommerce session only: a logged-in customer's saved
 * address is not changed.
 */
final class PostcodeCheckEndpoint
{
    public const NAMESPACE = 'cb-frozen-delivery/v1';
    public const ROUTE = '/postcode-check';

    public function __construct(private readonly FrozenDelivery $frozen)
    {
    }

    public function register(): void
    {
        add_action('rest_api_init', function (): void {
            register_rest_route(self::NAMESPACE, self::ROUTE, [
                'methods' => 'POST',
                'callback' => [$this, 'handle'],
                // Public: anyone may check a postcode; it only changes the caller's own session.
                'permission_callback' => '__return_true',
                'args' => [
                    'postcode' => ['type' => 'string', 'required' => true, 'maxLength' => 16],
                ],
            ]);
        });
    }

    public function handle(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        if (!$this->frozen->isActive()) {
            return new WP_Error('frozen_delivery_off', 'Frozen delivery is not available.', ['status' => 404]);
        }
        $check = PostcodeCheck::of((string) $request->get_param('postcode'), $this->frozen->settings->area());
        if ($check === null) {
            return new WP_Error('invalid_postcode', 'Enter a full Dutch postcode, for example 1011 AB.', ['status' => 400]);
        }
        $this->saveForCustomer($check->postcode);

        $response = new WP_REST_Response($check->toResponse($this->frozen->text($this->frozen->settings->areaName)));
        $response->header('Cache-Control', 'no-store');
        return $response;
    }

    private function saveForCustomer(string $postcode): void
    {
        if (!WC()->session || !WC()->customer) {
            wc_load_cart(); // REST requests do not start the WooCommerce session.
        }
        $customer = WC()->customer;
        if (!$customer || !WC()->session) {
            return;
        }
        $customer->set_shipping_country('NL');
        $customer->set_shipping_postcode($postcode);
        if ($customer->get_billing_postcode() === '') {
            $customer->set_billing_country('NL');
            $customer->set_billing_postcode($postcode);
        }
        $customer->save();
        WC()->session->set_customer_session_cookie(true);
    }
}
