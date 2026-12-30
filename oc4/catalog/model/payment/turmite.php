<?php

namespace Opencart\Catalog\Model\Extension\Turmite\Payment;

use Turmite\OpenCart\Settings;

require_once DIR_EXTENSION . 'turmite/system/library/turmite/autoload.php';

class Turmite extends \Opencart\System\Engine\Model
{
    /**
     * @param array<string, mixed> $address
     *
     * @return array<string, mixed>
     */
    public function getMethods(array $address = []): array
    {
        // The payment method takes one payment. It cannot renew a subscription.
        if ($this->cart->hasSubscription() || !Settings::isAvailable($this->registry, $address)) {
            return [];
        }
        $this->load->language('extension/turmite/payment/turmite', '', 'en-gb');
        $this->load->language('extension/turmite/payment/turmite');
        $title = Settings::text($this->config, 'title', $this->language->get('text_title'));

        return [
            'code' => 'turmite',
            'name' => $title,
            'option' => ['turmite' => ['code' => 'turmite.turmite', 'name' => $title]],
            'sort_order' => (int) $this->config->get('payment_turmite_sort_order'),
        ];
    }
}
