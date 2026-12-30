<?php

use Turmite\OpenCart\OrderPanel;
use Turmite\OpenCart\Settings;
use Turmite\OpenCart\Store;

require_once DIR_SYSTEM . 'library/turmite/autoload.php';

/**
 * Settings page and order tab.
 */
class ControllerExtensionPaymentTurmite extends Controller
{
    private const ROUTE = 'extension/payment/turmite';

    public function index()
    {
        $this->load->language(self::ROUTE);
        $this->load->model('localisation/language');
        $this->load->model('localisation/order_status');
        $this->load->model('localisation/geo_zone');
        $token = 'user_token=' . $this->session->data['user_token'];
        $languages = $this->model_localisation_language->getLanguages();
        $languageIds = array_map('intval', array_values(array_column($languages, 'language_id')));

        $errors = [];
        if ($this->request->server['REQUEST_METHOD'] === 'POST') {
            $errors = $this->save($languageIds);
            if (!$errors) {
                $this->session->data['success'] = $this->language->get('text_success');
                $this->response->redirect($this->url->link('marketplace/extension', $token . '&type=payment', true));

                return;
            }
        }

        $this->document->setTitle($this->language->get('heading_title'));
        $data = Settings::forForm($this->config, $languageIds, $this->checkoutTexts());
        $data['errors'] = $errors;
        $data['languages'] = $languages;
        $data['geo_zones'] = $this->model_localisation_geo_zone->getGeoZones();
        $data['statuses'] = $this->statuses($data);
        $data['text_ipn'] = sprintf($this->language->get('text_ipn'), '<code>' . $this->catalogUrl() . 'index.php?route=' . self::ROUTE . '/ipn</code>');
        $data['action'] = $this->url->link(self::ROUTE, $token, true);
        $data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=payment', true);
        $data['breadcrumbs'] = [
            ['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)],
            ['text' => $this->language->get('text_extension'), 'href' => $data['cancel']],
            ['text' => $this->language->get('heading_title'), 'href' => $data['action']],
        ];
        foreach (['header', 'column_left', 'footer'] as $part) {
            $data[$part] = $this->load->controller('common/' . $part);
        }
        $this->response->setOutput($this->load->view(self::ROUTE, $data));
    }

    /**
     * OpenCart calls this when the payment method is installed. The tables stay after an uninstall, because open orders
     * need them when the extension comes back.
     */
    public function install()
    {
        if ($this->user->hasPermission('modify', 'extension/extension/payment')) {
            (new Store($this->db))->createTables();
        }
    }

    /**
     * The Turmite tab on the order page.
     */
    public function order()
    {
        $texts = $this->load->language(self::ROUTE);

        return $this->load->view(self::ROUTE . '_order', OrderPanel::data($this->registry, (int) ($this->request->get['order_id'] ?? 0)) + $texts);
    }

    /**
     * @param int[] $languageIds
     *
     * @return array<string, string> error text by field name, empty when the settings are saved
     */
    private function save(array $languageIds): array
    {
        if (!$this->user->hasPermission('modify', self::ROUTE)) {
            return ['warning' => $this->language->get('error_permission')];
        }
        ['values' => $values, 'errors' => $errors] = Settings::fromPost($this->request->post, $this->config, $languageIds);
        if (!$errors) {
            $this->load->model('setting/setting');
            $this->model_setting_setting->editSetting(Settings::CODE, $values);

            return [];
        }
        // The form shows the posted values again. A secret is not one of them.
        foreach ($values as $key => $value) {
            if (!in_array($key, [Settings::CODE . '_api_key', Settings::CODE . '_ipn_secret'], true)) {
                $this->config->set($key, $value);
            }
        }

        return array_map([$this->language, 'get'], ['warning' => 'error_warning'] + $errors);
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array<int, array<string, mixed>>
     */
    private function statuses(array $values): array
    {
        $all = $this->model_localisation_order_status->getOrderStatuses();
        $paidIds = Settings::paidStatusIds($this->config);
        $paid = array_filter($all, static function (array $status) use ($paidIds): bool {
            return in_array((int) $status['order_status_id'], $paidIds, true);
        });
        $statuses = [];
        foreach (array_keys(Settings::STATUSES) as $name) {
            $statuses[] = [
                'name' => $name,
                'label' => $this->language->get('entry_' . $name . '_status'),
                'help' => $this->language->get('help_' . $name . '_status'),
                'value' => $values[$name . '_status_id'],
                'options' => $name === 'paid' ? $paid : $all,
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
        require DIR_CATALOG . 'language/en-gb/extension/payment/turmite.php';

        return ['title' => $_['text_title'], 'description' => $_['text_description']];
    }

    private function catalogUrl(): string
    {
        return $this->config->get('config_secure') ? HTTPS_CATALOG : HTTP_CATALOG;
    }
}
