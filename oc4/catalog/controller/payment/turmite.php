<?php

namespace Opencart\Catalog\Controller\Extension\Turmite\Payment;

use Turmite\OpenCart\Gateway;
use Turmite\OpenCart\Settings;

require_once DIR_EXTENSION . 'turmite/system/library/turmite/autoload.php';

/**
 * Checkout button, IPN and return page.
 */
class Turmite extends \Opencart\System\Engine\Controller
{
    private const ROUTE = 'extension/turmite/payment/turmite';

    /**
     * The confirm step of the checkout.
     */
    public function index(): string
    {
        $this->loadTexts();

        return $this->load->view(self::ROUTE, [
            'description' => nl2br(Settings::text($this->config, 'description', $this->language->get('text_description'))),
            'confirm' => 'index.php?route=' . self::ROUTE . '.confirm&language=' . $this->config->get('config_language'),
            'button_pay' => $this->language->get('button_pay'),
            'error_payment' => $this->language->get('error_payment'),
        ]);
    }

    /**
     * Makes the invoice and answers with its URL.
     */
    public function confirm(): void
    {
        $this->loadTexts();
        $orderId = (int) ($this->session->data['order_id'] ?? 0);
        $json = [];
        if ($this->request->server['REQUEST_METHOD'] !== 'POST' || ($this->session->data['payment_method']['code'] ?? '') !== 'turmite.turmite') {
            $json['error'] = $this->language->get('error_payment');
        } else {
            $order = $this->gatewayOrder($orderId);
            $url = $order ? $this->gateway()->start($order, [
                'ipn' => $this->url->link(self::ROUTE . '.ipn', '', true),
                'success' => $this->url->link(self::ROUTE . '.success', 'language=' . $this->config->get('config_language'), true),
                'cancel' => $this->url->link(self::ROUTE . '.cancel', 'language=' . $this->config->get('config_language'), true),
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
    public function ipn(): void
    {
        $this->loadTexts();
        $status = $this->gateway()->handleIpn((string) file_get_contents('php://input'), $this->request->server);
        http_response_code($status);
        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode(['ok' => $status === 200]));
    }

    /**
     * The page after the payment. It never changes the order.
     */
    public function success(): void
    {
        $this->load->language('checkout/success');
        $this->loadTexts();
        if (isset($this->session->data['turmite_clear_cart'])) {
            $this->cart->clear();
            foreach (['turmite_clear_cart', 'payment_method', 'payment_methods', 'shipping_method', 'shipping_methods', 'comment', 'agree', 'coupon', 'reward'] as $key) {
                unset($this->session->data[$key]);
            }
        }

        $language = 'language=' . $this->config->get('config_language');
        $title = $this->load->language('checkout/success')['heading_title'];
        $this->document->setTitle($title);
        $data = [
            'heading_title' => $title,
            'text_message' => $this->statusMessage(),
            'button_continue' => $this->language->get('button_continue'),
            'continue' => $this->url->link('common/home', $language),
            'breadcrumbs' => [
                ['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/home', $language)],
                ['text' => $title, 'href' => $this->url->link(self::ROUTE . '.success', $language)],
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
    public function cancel(): void
    {
        $this->loadTexts();
        if (isset($this->session->data['turmite_order_id'])) {
            $this->gateway()->cancel((int) $this->session->data['turmite_order_id']);
            unset($this->session->data['turmite_order_id'], $this->session->data['turmite_clear_cart']);
        }
        $this->response->redirect($this->url->link('checkout/checkout', 'language=' . $this->config->get('config_language'), true));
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
            fn (int $orderId): array => $this->gatewayOrder($orderId),
            function (int $orderId, int $statusId, string $comment, bool $notify): void {
                $this->model_checkout_order->addHistory($orderId, $statusId, $comment, $notify);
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
     * OpenCart 4 has no fallback for a language without a file of this extension, so load the English texts first.
     */
    private function loadTexts(): void
    {
        $this->load->language(self::ROUTE, '', 'en-gb');
        $this->load->language(self::ROUTE);
    }
}
