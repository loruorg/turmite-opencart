<?php

namespace Opencart\Admin\Controller\Extension\Turmite\Payment;

use Turmite\OpenCart\OrderPanel;
use Turmite\OpenCart\Settings;
use Turmite\OpenCart\Store;

require_once DIR_EXTENSION . 'turmite/system/library/turmite/autoload.php';

/**
 * Settings page and order tab.
 */
class Turmite extends \Opencart\System\Engine\Controller
{
    private const ROUTE = 'extension/turmite/payment/turmite';

    public function index(): void
    {
        $this->loadTexts();
        $this->document->setTitle($this->language->get('heading_title'));
        $token = 'user_token=' . $this->session->data['user_token'];

        $this->load->model('localisation/language');
        $this->load->model('localisation/order_status');
        $this->load->model('localisation/geo_zone');
        $languages = $this->model_localisation_language->getLanguages();
        $data = Settings::forForm($this->config, array_map('intval', array_column($languages, 'language_id')), $this->checkoutTexts());
        $data['languages'] = $languages;
        $data['geo_zones'] = $this->model_localisation_geo_zone->getGeoZones();
        $data['statuses'] = $this->statuses($data);
        $data['text_ipn'] = sprintf($this->language->get('text_ipn'), '<code>' . HTTP_CATALOG . 'index.php?route=' . self::ROUTE . '.ipn</code>');
        $data['save'] = $this->url->link(self::ROUTE . '.save', $token);
        $data['back'] = $this->url->link('marketplace/extension', $token . '&type=payment');
        $data['breadcrumbs'] = [
            ['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
            ['text' => $this->language->get('text_extension'), 'href' => $data['back']],
            ['text' => $this->language->get('heading_title'), 'href' => $this->url->link(self::ROUTE, $token)],
        ];
        foreach (['header', 'column_left', 'footer'] as $part) {
            $data[$part] = $this->load->controller('common/' . $part);
        }
        $this->response->setOutput($this->load->view(self::ROUTE, $data));
    }

    public function save(): void
    {
        $this->loadTexts();
        $json = [];
        if (!$this->user->hasPermission('modify', self::ROUTE)) {
            $json['error']['warning'] = $this->language->get('error_permission');
        } else {
            $this->load->model('localisation/language');
            $languageIds = array_map('intval', array_column($this->model_localisation_language->getLanguages(), 'language_id'));
            ['values' => $values, 'errors' => $errors] = Settings::fromPost($this->request->post, $this->config, $languageIds);
            foreach ($errors as $field => $key) {
                $json['error'][str_replace('_', '-', $field)] = $this->language->get($key);
            }
            if ($errors) {
                $json['error']['warning'] = $this->language->get('error_warning');
            } else {
                $this->load->model('setting/setting');
                $this->model_setting_setting->editSetting(Settings::CODE, $values);
                $json['success'] = $this->language->get('text_success');
            }
        }
        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode($json));
    }

    /**
     * OpenCart calls this when the payment method is installed. The tables stay after an uninstall, because an update
     * of the extension is an uninstall and an install, and open orders need them.
     */
    public function install(): void
    {
        if ($this->user->hasPermission('modify', 'extension/payment')) {
            (new Store($this->db))->createTables();
        }
    }

    /**
     * The Turmite tab on the order page.
     */
    public function order(): string
    {
        $this->loadTexts();
        // OpenCart reads the tab title with this prefix, also when the admin language has no file of this extension.
        $this->load->language(self::ROUTE, 'extension', 'en-gb');

        return $this->load->view(
            self::ROUTE . '_order',
            OrderPanel::data($this->registry, (int) ($this->request->get['order_id'] ?? 0)) + $this->language->all()
        );
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array<int, array<string, mixed>>
     */
    private function statuses(array $values): array
    {
        $all = $this->model_localisation_order_status->getOrderStatuses();
        $paid = Settings::paidStatusIds($this->config);
        $statuses = [];
        foreach (array_keys(Settings::STATUSES) as $name) {
            $statuses[] = [
                'name' => $name,
                'label' => $this->language->get('entry_' . $name . '_status'),
                'help' => $this->language->get('help_' . $name . '_status'),
                'value' => $values[$name . '_status_id'],
                'options' => $name !== 'paid' ? $all : array_filter($all, static fn (array $status): bool => in_array((int) $status['order_status_id'], $paid, true)),
            ];
        }

        return $statuses;
    }

    /**
     * @return array{title: string, description: string} texts that the checkout uses when the fields are empty
     */
    private function checkoutTexts(): array
    {
        $_ = [];
        require DIR_EXTENSION . 'turmite/catalog/language/en-gb/payment/turmite.php';

        return ['title' => $_['text_title'], 'description' => $_['text_description']];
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
