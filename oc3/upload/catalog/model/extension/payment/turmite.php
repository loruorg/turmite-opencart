<?php

use Turmite\OpenCart\Settings;

require_once DIR_SYSTEM . 'library/turmite/autoload.php';

class ModelExtensionPaymentTurmite extends Model
{
    /**
     * @param array<string, mixed> $address
     * @param float $total
     *
     * @return array<string, mixed>
     */
    public function getMethod($address, $total)
    {
        // The payment method takes one payment. It cannot renew a recurring product.
        if ($total <= 0 || $this->cart->hasRecurringProducts() || !Settings::isAvailable($this->registry, (array) $address)) {
            return [];
        }
        $this->load->language('extension/payment/turmite');

        return [
            'code' => 'turmite',
            'title' => Settings::text($this->config, 'title', $this->language->get('text_title')),
            'terms' => '',
            'sort_order' => (int) $this->config->get('payment_turmite_sort_order'),
        ];
    }
}
