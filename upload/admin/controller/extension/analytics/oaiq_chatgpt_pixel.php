<?php
class ControllerExtensionAnalyticsOaiqChatgptPixel extends Controller {
	const P = 'analytics_oaiq_chatgpt_pixel_';
	const CODE = 'oaiq_chatgpt_pixel';
	private $error = array();

	private $fields = array(
		'status' => 0, 'pixel_id' => '', 'user_data' => 1, 'phone_prefix' => '', 'consent' => 0,
		'capi_status' => 0, 'capi_key' => '', 'log' => 0,
	);

	public function index() {
		$this->load->language('extension/analytics/oaiq_chatgpt_pixel');
		$this->document->setTitle($this->language->get('heading_title'));
		$this->load->model('setting/setting');

		$store_id = isset($this->request->get['store_id']) ? (int)$this->request->get['store_id'] : 0;
		$token = 'user_token=' . $this->session->data['user_token'];

		if ($this->request->server['REQUEST_METHOD'] == 'POST' && $this->validate()) {
			$this->model_setting_setting->editSetting('analytics_' . self::CODE, $this->sanitize($this->request->post, $store_id), $store_id);
			$this->registerEvents();
			$this->session->data['success'] = $this->language->get('text_success');
			$this->response->redirect($this->url->link('extension/analytics/' . self::CODE, $token . '&store_id=' . $store_id, true));
		}

		$data = array();
		foreach (array('heading_title', 'text_edit', 'text_enabled', 'text_disabled', 'button_save', 'button_cancel') as $k) {
			$data[$k] = $this->language->get($k);
		}
		$data['error_warning'] = isset($this->error['warning']) ? $this->error['warning'] : '';
		$data['success'] = '';
		if (isset($this->session->data['success'])) {
			$data['success'] = $this->session->data['success'];
			unset($this->session->data['success']);
		}

		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=analytics', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/analytics/' . self::CODE, $token . '&store_id=' . $store_id, true)),
		);
		$data['action'] = $this->url->link('extension/analytics/' . self::CODE, $token . '&store_id=' . $store_id, true);
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=analytics', true);
		$data['P'] = self::P;

		foreach ($this->fields as $name => $default) {
			$v = $this->model_setting_setting->getSettingValue(self::P . $name, $store_id);
			$data[$name] = ($v === null || $v === false || $v === '') ? $default : $v;
		}
		// The API key is never sent back to the browser.
		$data['capi_key_set'] = $data['capi_key'] !== '';
		$data['capi_key'] = '';

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');
		$this->response->setOutput($this->load->view('extension/analytics/' . self::CODE, $data));
	}

	public function install() {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "oaiq_chatgpt_pixel_order` (
			`order_id` INT(11) NOT NULL,
			`oppref` VARCHAR(512) NOT NULL DEFAULT '',
			`obref` VARCHAR(256) NOT NULL DEFAULT '',
			`ip` VARCHAR(64) NOT NULL DEFAULT '',
			`user_agent` VARCHAR(512) NOT NULL DEFAULT '',
			`source_url` VARCHAR(1024) NOT NULL DEFAULT '',
			`sent` TINYINT(1) NOT NULL DEFAULT '0',
			`date_added` DATETIME NOT NULL,
			PRIMARY KEY (`order_id`)
		) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4");
		$this->registerEvents();
	}

	public function uninstall() {
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode(self::CODE);
		$this->db->query("DROP TABLE IF EXISTS `" . DB_PREFIX . "oaiq_chatgpt_pixel_order`");
	}

	/** Also run on every save, so an update over an older version needs no reinstall. */
	private function registerEvents() {
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode(self::CODE);
		$base = 'extension/analytics/' . self::CODE . '/';
		$this->model_setting_event->addEvent(self::CODE, 'catalog/controller/checkout/success/before', $base . 'successBefore');
		$this->model_setting_event->addEvent(self::CODE, 'catalog/controller/checkout/cart/add/after', $base . 'cartAddAfter');
		$this->model_setting_event->addEvent(self::CODE, 'catalog/model/checkout/order/addOrder/after', $base . 'addOrderAfter');
		$this->model_setting_event->addEvent(self::CODE, 'catalog/model/checkout/order/addOrderHistory/after', $base . 'addOrderHistoryAfter');
	}

	private function sanitize(array $in, $store_id) {
		$out = array();
		foreach ($this->fields as $name => $default) {
			$v = isset($in[self::P . $name]) ? $in[self::P . $name] : $default;
			$out[self::P . $name] = is_array($v) ? $default : trim((string)$v);
		}
		foreach (array('status', 'user_data', 'consent', 'capi_status', 'log') as $f) {
			$out[self::P . $f] = $out[self::P . $f] ? 1 : 0;
		}
		$out[self::P . 'pixel_id'] = preg_replace('/[^A-Za-z0-9_-]/', '', $out[self::P . 'pixel_id']);
		$out[self::P . 'phone_prefix'] = preg_replace('/\D/', '', $out[self::P . 'phone_prefix']);
		if ($out[self::P . 'capi_key'] === '') {
			$this->load->model('setting/setting');
			$out[self::P . 'capi_key'] = (string)$this->model_setting_setting->getSettingValue(self::P . 'capi_key', $store_id);
		}

		return $out;
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/analytics/' . self::CODE)) {
			$this->error['warning'] = $this->language->get('error_permission');
		} elseif (!empty($this->request->post[self::P . 'status']) && !preg_match('/^[A-Za-z0-9_-]{6,64}$/', trim((string)$this->request->post[self::P . 'pixel_id']))) {
			$this->error['warning'] = $this->language->get('error_pixel_id');
		}

		return !$this->error;
	}
}
