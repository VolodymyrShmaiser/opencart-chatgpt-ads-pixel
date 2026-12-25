<?php
/**
 * ChatGPT Ads Pixel: event data, user data hashing, order click data and Conversions API.
 */
class ModelExtensionAnalyticsOaiqChatgptPixel extends Model {
	const P = 'analytics_oaiq_chatgpt_pixel_';
	const API = 'https://bzr.openai.com/v1/events';

	public function cfg($name, $default = null) {
		$v = $this->config->get(self::P . $name);

		return ($v === null || $v === '') ? $default : $v;
	}

	/* ---------- money ---------- */

	/** Amount in the shop's default currency → integer minor units of $currency. */
	public function minor($amount, $currency, $value = '') {
		$converted = (float)$this->currency->format($amount, $currency, $value, false);

		return (int)round($converted * pow(10, $this->minorDigits($currency)));
	}

	/** ISO 4217 minor unit digits. The shop's "decimal places" only control how prices are displayed. */
	private function minorDigits($currency) {
		if (in_array($currency, array('BIF', 'CLP', 'DJF', 'GNF', 'ISK', 'JPY', 'KMF', 'KRW', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'), true)) {
			return 0;
		}

		return in_array($currency, array('BHD', 'IQD', 'JOD', 'KWD', 'LYD', 'OMR', 'TND'), true) ? 3 : 2;
	}

	/** Price change of the chosen options: product_option_id => value id, or a list of ids for checkboxes. */
	private function optionsPrice($product_id, array $options) {
		$sum = 0.0;
		foreach ($options as $product_option_id => $value) {
			$ids = array_filter(array_map('intval', is_array($value) ? $value : array($value)));
			if (!$ids) {
				continue;
			}
			$q = $this->db->query("SELECT price, price_prefix FROM `" . DB_PREFIX . "product_option_value` WHERE product_id = '" . (int)$product_id . "'
				AND product_option_id = '" . (int)$product_option_id . "' AND product_option_value_id IN (" . implode(',', $ids) . ")");
			foreach ($q->rows as $r) {
				$sum += $r['price_prefix'] == '-' ? -(float)$r['price'] : (float)$r['price'];
			}
		}

		return $sum;
	}

	public function productPrice($product_id, array $options = array()) {
		$this->load->model('catalog/product');
		$p = $this->model_catalog_product->getProduct($product_id);
		if (!$p) {
			return null;
		}
		$price = ($p['special'] !== null && (float)$p['special'] > 0) ? $p['special'] : $p['price'];
		$price = (float)$price + $this->optionsPrice($product_id, $options);

		return array(
			'name'  => html_entity_decode($p['name'], ENT_QUOTES, 'UTF-8'),
			'price' => $this->tax->calculate($price, $p['tax_class_id'], $this->config->get('config_tax')),
		);
	}

	/** contents_viewed for a product page. */
	public function productEvent($product_id) {
		$p = $this->productPrice($product_id);
		if (!$p) {
			return null;
		}
		$cur = $this->session->data['currency'];
		$amount = $this->minor($p['price'], $cur);

		return array(
			'type'     => 'contents',
			'amount'   => $amount,
			'currency' => $cur,
			'contents' => array(array('id' => (string)$product_id, 'name' => $p['name'], 'content_type' => 'product', 'quantity' => 1, 'amount' => $amount, 'currency' => $cur)),
		);
	}

	/** items_added after a successful cart/add. */
	public function cartAddEvent($product_id, $quantity, array $options = array()) {
		$p = $this->productPrice($product_id, $options);
		if (!$p) {
			return null;
		}
		$cur = $this->session->data['currency'];
		$unit = $this->minor($p['price'], $cur);
		$qty = max(1, (int)$quantity);

		return array(
			'type'     => 'contents',
			'amount'   => $unit * $qty,
			'currency' => $cur,
			'contents' => array(array('id' => (string)$product_id, 'name' => $p['name'], 'content_type' => 'product', 'quantity' => $qty, 'amount' => $unit, 'currency' => $cur)),
		);
	}

	/** checkout_started from the current cart. */
	public function cartEvent() {
		$cur = $this->session->data['currency'];
		$contents = array();
		foreach ($this->cart->getProducts() as $p) {
			$unit = $this->tax->calculate($p['price'], $p['tax_class_id'], $this->config->get('config_tax'));
			$contents[] = array(
				'id' => (string)$p['product_id'], 'name' => html_entity_decode($p['name'], ENT_QUOTES, 'UTF-8'), 'content_type' => 'product',
				'quantity' => (int)$p['quantity'], 'amount' => $this->minor($unit, $cur), 'currency' => $cur,
			);
		}
		if (!$contents) {
			return null;
		}

		return array('type' => 'contents', 'amount' => $this->minor($this->cart->getTotal(), $cur), 'currency' => $cur, 'contents' => $contents);
	}

	/** order_created for an order (same data for the pixel and the Conversions API). */
	public function orderEvent(array $order) {
		$this->load->model('checkout/order');
		$cur = $order['currency_code'];
		$contents = array();
		foreach ($this->model_checkout_order->getOrderProducts($order['order_id']) as $p) {
			$contents[] = array(
				'id' => (string)$p['product_id'], 'name' => html_entity_decode($p['name'], ENT_QUOTES, 'UTF-8'), 'content_type' => 'product',
				'quantity' => (int)$p['quantity'], 'amount' => $this->minor($p['price'] + $p['tax'], $cur, $order['currency_value']), 'currency' => $cur,
			);
		}

		return array('type' => 'contents', 'amount' => $this->minor($order['total'], $cur, $order['currency_value']), 'currency' => $cur, 'contents' => $contents);
	}

	/* ---------- user data (SHA-256 of normalized values) ---------- */

	private function h($v) {
		return ($v === '' || $v === null) ? '' : hash('sha256', $v);
	}

	private function normEmail($v) {
		$v = strtolower(trim((string)$v));

		return strpos($v, '@') ? $v : '';
	}

	private function normName($v) {
		$v = mb_strtolower(trim(html_entity_decode((string)$v, ENT_QUOTES, 'UTF-8')), 'UTF-8');

		return preg_replace('/[\s\x21-\x2F\x3A-\x40\x5B-\x60\x7B-\x7E]+/u', '', $v);
	}

	private function normPhone($v, $country) {
		$d = preg_replace('/\D/', '', (string)$v);
		$prefix = preg_replace('/\D/', '', (string)$this->cfg('phone_prefix', ''));
		// Local number with a trunk 0 (e.g. UA 0671234567 → 380671234567): use the calling code from settings.
		if ($prefix !== '' && $d !== '' && $d[0] === '0' && substr($d, 0, 2) !== '00') {
			$d = $prefix . substr($d, 1);
		}
		$d = ltrim($d, '0');

		return (strlen($d) >= 8 && strlen($d) <= 15) ? $d : '';
	}

	/** Pixel format: {email_sha256, phone_number_sha256, ...}. */
	public function pixelUser(array $src) {
		return array_filter(array(
			'email_sha256'        => $this->h($this->normEmail(isset($src['email']) ? $src['email'] : '')),
			'phone_number_sha256' => $this->h($this->normPhone(isset($src['telephone']) ? $src['telephone'] : '', isset($src['country']) ? $src['country'] : '')),
			'external_id_sha256'  => !empty($src['customer_id']) ? $this->h((string)$src['customer_id']) : '',
			'first_name_sha256'   => $this->h($this->normName(isset($src['firstname']) ? $src['firstname'] : '')),
			'last_name_sha256'    => $this->h($this->normName(isset($src['lastname']) ? $src['lastname'] : '')),
			'country'             => (isset($src['country']) && preg_match('/^[A-Z]{2}$/', $src['country'])) ? $src['country'] : '',
			'city'                => isset($src['city']) ? mb_substr(trim((string)$src['city']), 0, 128) : '',
			'postal_code'         => isset($src['postcode']) ? mb_substr(trim((string)$src['postcode']), 0, 32) : '',
		));
	}

	public function orderUserSource(array $o) {
		$iso = strtoupper((string)(!empty($o['shipping_iso_code_2']) ? $o['shipping_iso_code_2'] : $o['payment_iso_code_2']));

		return array(
			'email' => $o['email'], 'telephone' => $o['telephone'], 'customer_id' => $o['customer_id'],
			'firstname' => $o['firstname'], 'lastname' => $o['lastname'], 'country' => $iso,
			'city' => $o['shipping_city'] ? $o['shipping_city'] : $o['payment_city'],
			'postcode' => $o['shipping_postcode'] ? $o['shipping_postcode'] : $o['payment_postcode'],
		);
	}

	/* ---------- click data stored with the order ---------- */

	public function saveOrderClick($order_id, array $row) {
		$this->db->query("REPLACE INTO `" . DB_PREFIX . "oaiq_chatgpt_pixel_order` SET
			order_id = '" . (int)$order_id . "',
			oppref = '" . $this->db->escape(mb_substr($row['oppref'], 0, 512)) . "',
			obref = '" . $this->db->escape(mb_substr($row['obref'], 0, 256)) . "',
			ip = '" . $this->db->escape(mb_substr($row['ip'], 0, 64)) . "',
			user_agent = '" . $this->db->escape(mb_substr($row['user_agent'], 0, 512)) . "',
			source_url = '" . $this->db->escape(mb_substr($row['source_url'], 0, 1024)) . "',
			sent = 0, date_added = NOW()");
	}

	public function getOrderClick($order_id) {
		$q = $this->db->query("SELECT * FROM `" . DB_PREFIX . "oaiq_chatgpt_pixel_order` WHERE order_id = '" . (int)$order_id . "'");

		return $q->row;
	}

	public function markSent($order_id) {
		$this->db->query("UPDATE `" . DB_PREFIX . "oaiq_chatgpt_pixel_order` SET sent = 1 WHERE order_id = '" . (int)$order_id . "'");
	}

	/* ---------- Conversions API ---------- */

	/**
	 * In consent mode the server may send an order only if the visitor agreed. The pixel keeps its
	 * __oppref/__obref cookies only with consent (oaiq("consent", false) removes them), so without
	 * either of them there is no consent.
	 */
	public function hasConsent($oppref, $obref) {
		return !$this->cfg('consent') || (string)$oppref !== '' || (string)$obref !== '';
	}

	/** Statuses OpenCart itself treats as a real order (System → Settings → Option). */
	private function orderStatuses() {
		return array_filter(array_map('intval', array_merge((array)$this->config->get('config_processing_status'), (array)$this->config->get('config_complete_status'))));
	}

	/** Sends again a few recent orders whose request failed. */
	public function retryUnsent($except_id) {
		$statuses = $this->orderStatuses();
		if (!$statuses) {
			return;
		}
		$q = $this->db->query("SELECT c.order_id FROM `" . DB_PREFIX . "oaiq_chatgpt_pixel_order` c
			INNER JOIN `" . DB_PREFIX . "order` o ON (o.order_id = c.order_id)
			WHERE c.sent = 0 AND c.order_id <> '" . (int)$except_id . "' AND c.date_added > DATE_SUB(NOW(), INTERVAL 6 DAY)
				AND o.store_id = '" . (int)$this->config->get('config_store_id') . "' AND o.order_status_id IN (" . implode(',', $statuses) . ")
			ORDER BY c.order_id DESC LIMIT 3");
		foreach ($q->rows as $r) {
			$this->sendOrder((int)$r['order_id']);
		}
	}

	/** Sends order_created for a confirmed order once. Same id as the pixel's event_id → deduplicated. */
	public function sendOrder($order_id) {
		$key = (string)$this->cfg('capi_key');
		$pixel = (string)$this->cfg('pixel_id');
		if (!$this->cfg('capi_status') || $key === '' || $pixel === '') {
			return;
		}

		$click = $this->getOrderClick($order_id);
		if ($click && $click['sent']) {
			return;
		}
		if (!$this->hasConsent($click ? $click['oppref'] : '', $click ? $click['obref'] : '')) {
			return;
		}

		$this->load->model('checkout/order');
		$order = $this->model_checkout_order->getOrder($order_id);
		// Failed, denied or canceled payments also set a status, but they are not conversions.
		if (!$order || !in_array((int)$order['order_status_id'], $this->orderStatuses(), true)) {
			return;
		}

		$with_user = (bool)$this->cfg('user_data', 1);
		$u = $with_user ? $this->pixelUser($this->orderUserSource($order)) : array();
		$user = array();
		$map = array('email_sha256' => 'emails_sha256', 'phone_number_sha256' => 'phone_numbers_sha256', 'external_id_sha256' => 'external_ids_sha256',
			'first_name_sha256' => 'first_names_sha256', 'last_name_sha256' => 'last_names_sha256', 'country' => 'countries', 'city' => 'cities', 'postal_code' => 'postal_codes');
		foreach ($map as $from => $to) {
			if (isset($u[$from])) {
				$user[$to] = array($u[$from]);
			}
		}
		$ip = $click ? $click['ip'] : $order['ip'];
		$ua = $click ? $click['user_agent'] : $order['user_agent'];
		if ($with_user && $ip) {
			$user['ip_address'] = $ip;
		}
		if ($with_user && $ua) {
			$user['user_agent'] = $ua;
		}
		if ($click && $click['obref'] !== '') {
			$user['obref'] = $click['obref'];
		}

		$source = ($click && $click['source_url']) ? $click['source_url'] : rtrim($this->config->get('config_ssl') ? $this->config->get('config_ssl') : $this->config->get('config_url'), '/') . '/index.php?route=checkout/success';
		$event = array(
			'id'            => 'order_' . (int)$order_id,
			'type'          => 'order_created',
			'timestamp_ms'  => min(time(), strtotime($order['date_added'])) * 1000,
			'action_source' => 'web',
			'source_url'    => $source,
			'data'          => $this->orderEvent($order),
		);
		if ($user) {
			$event['user'] = $user;
		}
		if ($click && $click['oppref'] !== '') {
			$event['oppref'] = $click['oppref'];
		}
		if (time() - strtotime($order['date_added']) > 6 * 86400) {
			return; // the API accepts events from the last 7 days only
		}

		$body = json_encode(array('integration_source' => 'opencart-oaiq-chatgpt-pixel', 'events' => array($event)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		$ch = curl_init(self::API . '?pid=' . rawurlencode($pixel));
		curl_setopt_array($ch, array(
			CURLOPT_POST           => true,
			CURLOPT_POSTFIELDS     => $body,
			CURLOPT_HTTPHEADER     => array('Authorization: Bearer ' . $key, 'Content-Type: application/json'),
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT        => 5,
			CURLOPT_CONNECTTIMEOUT => 2,
		));
		$resp = curl_exec($ch);
		$code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
		$err = curl_error($ch);
		curl_close($ch);

		if ($code >= 200 && $code < 300) {
			if (!$click) {
				$this->saveOrderClick($order_id, array('oppref' => '', 'obref' => '', 'ip' => '', 'user_agent' => '', 'source_url' => ''));
			}
			$this->markSent($order_id);
		}
		if ($this->cfg('log') || $code < 200 || $code >= 300) {
			$log = new Log('oaiq_chatgpt_pixel.log');
			$log->write(preg_replace('/[\r\n]+/', ' ', 'CAPI order ' . (int)$order_id . ': HTTP ' . $code . ' ' . ($err ? $err : substr((string)$resp, 0, 500))));
		}
	}
}
