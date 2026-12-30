<?php

use Turmite\OpenCart\Gateway;
use Turmite\OpenCart\Settings;

require_once DIR_SYSTEM . 'library/turmite/autoload.php';

/**
 * Checkout button, IPN and return page.
 */
class ControllerExtensionPaymentTurmite extends Controller
{
    private const ROUTE = 'extension/payment/turmite';

    /**
     * The confirm step of the checkout.
     */
    public function index()
    {
        $this->load->language(self::ROUTE);

        return $this->load->view(self::ROUTE, [
            'description' => nl2br(Settings::text($this->config, 'description', $this->language->get('text_description'))),
            'confirm' => 'index.php?route=' . self::ROUTE . '/confirm',
            'button_pay' => $this->language->get('button_pay'),
            'text_loading' => $this->language->get('text_loading'),
            'error_payment' => $this->language->get('error_payment'),
        ]);
    }

    /**
     * Makes the invoice and answers with its URL.
     */
    public function confirm()
    {
        $this->load->language(self::ROUTE);
        $orderId = (int) ($this->session->data['order_id'] ?? 0);
        $json = [];
        if ($this->request->server['REQUEST_METHOD'] !== 'POST' || ($this->session->data['payment_method']['code'] ?? '') !== 'turmite') {
            $json['error'] = $this->language->get('error_payment');
        } else {
            $order = $this->gatewayOrder($orderId);
            $url = $order ? $this->gateway()->start($order, [
                'ipn' => $this->link(self::ROUTE . '/ipn'),
                'success' => $this->link(self::ROUTE . '/success'),
                'cancel' => $this->link(self::ROUTE . '/cancel'),
            ]) : null;
            if ($url !== null) {
                // The placed order keeps its content. When the customer comes back to the checkout, OpenCart makes a new order.
                $this->session->data['turmite_order_id'] = $orderId;
                $this->session->data['turmite_clear_cart'] = true;
                unset($this->session->data['order_id']);
                $json['redirect'] = $url;
            } else {
                $json['error'] = $this->language->get($order ? 'error_payment' : 'error_order');
            }
        }
        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode($json));
    }

    /**
     * Receives the payment updates (IPN) of the Turmite server. The signature is the only access control.
     */
    public function ipn()
    {
        $this->load->language(self::ROUTE);
        $status = $this->gateway()->handleIpn((string) file_get_contents('php://input'), $this->request->server);
        http_response_code($status);
        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode(['ok' => $status === 200]));
    }

    /**
     * The page after the payment. It never changes the order.
     */
    public function success()
    {
        $this->load->language('checkout/success');
        $title = $this->language->get('heading_title');
        $this->load->language(self::ROUTE);
        if (isset($this->session->data['turmite_clear_cart'])) {
            $this->cart->clear();
            $keys = [
                'turmite_clear_cart', 'payment_method', 'payment_methods', 'shipping_method', 'shipping_methods', 'guest',
                'comment', 'coupon', 'reward', 'voucher', 'vouchers', 'totals',
            ];
            foreach ($keys as $key) {
                unset($this->session->data[$key]);
            }
        }

        $this->document->setTitle($title);
        $data = [
            'heading_title' => $title,
            'text_message' => $this->statusMessage(),
            'button_continue' => $this->language->get('button_continue'),
            'continue' => $this->url->link('common/home'),
            'breadcrumbs' => [
                ['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/home')],
                ['text' => $title, 'href' => $this->url->link(self::ROUTE . '/success', '', true)],
            ],
        ];
        foreach (['column_left', 'column_right', 'content_top', 'content_bottom', 'footer', 'header'] as $part) {
            $data[$part] = $this->load->controller('common/' . $part);
        }
        $this->response->setOutput($this->load->view('common/success', $data));
    }

    /**
     * The customer comes back from the invoice without a payment. The cart still has the products.
     */
    public function cancel()
    {
        $this->load->language(self::ROUTE);
        if (isset($this->session->data['turmite_order_id'])) {
            $this->gateway()->cancel((int) $this->session->data['turmite_order_id']);
            unset($this->session->data['turmite_order_id'], $this->session->data['turmite_clear_cart']);
        }
        $this->response->redirect($this->link('checkout/checkout'));
    }

    private function statusMessage(): string
    {
        $status = ['paid' => false, 'url' => ''];
        if (isset($this->session->data['turmite_order_id'])) {
            $status = $this->gateway()->getStatus((int) $this->session->data['turmite_order_id']);
        }
        if ($status['paid']) {
            return '<p>' . $this->language->get('text_paid') . '</p>';
        }
        $html = '<p>' . $this->language->get('text_unconfirmed') . '</p>';
        if ($status['url'] !== '') {
            $html .= '<p><a href="' . htmlspecialchars($status['url'], ENT_QUOTES, 'UTF-8') . '">' . $this->language->get('text_open_payment') . '</a></p>';
        }

        return $html;
    }

    private function gateway(): Gateway
    {
        $this->load->model('checkout/order');

        return new Gateway(
            $this->registry,
            function (int $orderId): array {
                return $this->gatewayOrder($orderId);
            },
            function (int $orderId, int $statusId, string $comment, bool $notify): void {
                $this->model_checkout_order->addOrderHistory($orderId, $statusId, $comment, $notify);
            }
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function gatewayOrder(int $orderId): array
    {
        $this->load->model('checkout/order');

        return $this->model_checkout_order->getOrder($orderId) ?: [];
    }

    /**
     * OpenCart 3 makes links for HTML. The API needs a plain URL.
     */
    private function link(string $route): string
    {
        return str_replace('&amp;', '&', $this->url->link($route, '', true));
    }
}
