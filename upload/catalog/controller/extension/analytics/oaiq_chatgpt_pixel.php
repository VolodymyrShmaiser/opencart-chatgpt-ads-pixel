<?php
/**
 * ChatGPT Ads Pixel for OpenCart 3.0.x.
 * index() is rendered by common/header for enabled analytics extensions; the other public
 * methods are event handlers registered on install.
 */
class ControllerExtensionAnalyticsOaiqChatgptPixel extends Controller {
	const SDK = 'https://bzrcdn.openai.com/sdk/oaiq.min.js';

	/** Orders to send to the Conversions API at the end of this request. */
	private static $queue = array();

	public function index($status = null) {
		$this->load->model('extension/analytics/oaiq_chatgpt_pixel');
		$m = $this->model_extension_analytics_oaiq_chatgpt_pixel;

		$pixel = (string)$m->cfg('pixel_id');
		if (!$m->cfg('status') || !preg_match('/^[A-Za-z0-9_-]{6,64}$/', $pixel)) {
			return '';
		}

		$json = function ($v) {
			return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
		};

		$init = array('pixelId' => $pixel);
		$route = isset($this->request->get['route']) ? (string)$this->request->get['route'] : 'common/home';
		$events = array();

		// Order confirmation: order_created + the buyer's data.
		if ($route == 'checkout/success' && !empty($this->session->data['oaiq_order_id'])) {
			$order_id = (int)$this->session->data['oaiq_order_id'];
			unset($this->session->data['oaiq_order_id']);
			$this->load->model('checkout/order');
			$order = $this->model_checkout_order->getOrder($order_id);
			if ($order) {
				if ($m->cfg('user_data', 1)) {
					$user = $m->pixelUser($m->orderUserSource($order));
					if ($user) {
						$init['user'] = $user;
					}
				}
				$events[] = array('order_created', $m->orderEvent($order), array('event_id' => 'order_' . $order_id));
			}
		} elseif ($this->customer->isLogged() && $m->cfg('user_data', 1)) {
			$user = $m->pixelUser(array(
				'email' => $this->customer->getEmail(), 'telephone' => $this->customer->getTelephone(),
				'customer_id' => $this->customer->getId(), 'firstname' => $this->customer->getFirstName(), 'lastname' => $this->customer->getLastName(),
			));
			if ($user) {
				$init['user'] = $user;
			}
		}

		if ($route == 'product/product' && !empty($this->request->get['product_id'])) {
			$e = $m->productEvent((int)$this->request->get['product_id']);
			if ($e) {
				$events[] = array('contents_viewed', $e, null);
			}
		} elseif ($route == 'checkout/checkout') {
			$e = $m->cartEvent();
			if ($e) {
				$events[] = array('checkout_started', $e, null);
			}
		}

		// Runs synchronously in <head>, before theme scripts: if the landing URL carries the ChatGPT Ads
		// click id, keep it when any script rewrites the address with history.replaceState/pushState
		// (variant switchers, filters, SEO helpers), so the async pixel can still read it.
		$js = '(function(){var m=/[?&]oppref=([^&#]*)/.exec(location.search);if(!m||!window.history){return;}var v=m[1];["replaceState","pushState"].forEach(function(f){var o=history[f];if(typeof o!=="function"){return;}history[f]=function(s,t,u){if(arguments.length>2&&u!=null){try{var a=document.createElement("a");a.href=String(u);if(a.host===location.host&&!/[?&]oppref=/.test(a.search)){a.search=(a.search?a.search+"&":"?")+"oppref="+v;u=a.href;}}catch(e){}return o.call(this,s,t,u);}return o.apply(this,arguments);};});})();';
		$js .= '!function(w,d,s,u){if(w.oaiq)return;var q=function(){q.q.push(arguments)};q.q=[];w.oaiq=q;var j=d.createElement(s);j.async=1;j.src=u;var f=d.getElementsByTagName(s)[0];f.parentNode.insertBefore(j,f)}(window,document,"script",' . $json(self::SDK) . ');';
		if ($m->cfg('consent')) {
			// Wait for the cookie banner: call oaiq("consent", true) when the visitor agrees.
			$js .= 'oaiq("consent",false);';
		}
		$js .= 'oaiq("init",' . $json($init) . ');';
		foreach ($events as $e) {
			$js .= 'oaiq("measure",' . $json($e[0]) . ',' . $json($e[1]) . ($e[2] ? ',' . $json($e[2]) : '') . ');';
		}
		// items_added: cart/add responses carry the event prepared on the server (see cartAddAfter).
		$js .= '(function(){function hook(){if(!window.jQuery){return;}jQuery(document).ajaxSuccess(function(ev,xhr,s){var r=xhr&&xhr.responseJSON;if(r&&r.oaiq_event){oaiq("measure","items_added",r.oaiq_event);}});}if(document.readyState!=="loading"){hook();}else{document.addEventListener("DOMContentLoaded",hook);}})();';

		return '<script>' . $js . '</script>';
	}

	/** Event controller/checkout/success/before: remember the order before success() clears it. */
	public function successBefore(&$route = "", &$args = array()) {
		if (!empty($this->session->data['order_id'])) {
			$this->session->data['oaiq_order_id'] = (int)$this->session->data['order_id'];
		}
	}

	/** Event controller/checkout/cart/add/after: add items_added data to the JSON reply. */
	public function cartAddAfter(&$route = "", &$args = array(), &$output = null) {
		$this->load->model('extension/analytics/oaiq_chatgpt_pixel');
		if (!$this->model_extension_analytics_oaiq_chatgpt_pixel->cfg('status')) {
			return;
		}
		$json = json_decode((string)$this->response->getOutput(), true);
		if (!is_array($json) || empty($json['success']) || empty($this->request->post['product_id'])) {
			return;
		}
		$qty = isset($this->request->post['quantity']) ? (int)$this->request->post['quantity'] : 1;
		$options = isset($this->request->post['option']) && is_array($this->request->post['option']) ? $this->request->post['option'] : array();
		$event = $this->model_extension_analytics_oaiq_chatgpt_pixel->cartAddEvent((int)$this->request->post['product_id'], $qty, $options);
		if ($event) {
			$json['oaiq_event'] = $event;
			$this->response->setOutput(json_encode($json));
		}
	}

	/** Event model/checkout/order/addOrder/after: keep the ad click data of the buyer's browser. */
	public function addOrderAfter(&$route = "", &$args = array(), &$output = null) {
		$this->load->model('extension/analytics/oaiq_chatgpt_pixel');
		$m = $this->model_extension_analytics_oaiq_chatgpt_pixel;
		if (!$m->cfg('status') || !$m->cfg('capi_status') || !(int)$output) {
			return;
		}
		$c = $this->request->cookie;
		$s = $this->request->server;
		$oppref = isset($c['__oppref']) ? (string)$c['__oppref'] : '';
		$obref = isset($c['__obref']) ? (string)$c['__obref'] : '';
		if (!$m->hasConsent($oppref, $obref)) {
			return; // no consent: store nothing about the visitor, and sendOrder() will skip the order
		}
		$m->saveOrderClick((int)$output, array(
			'oppref'     => $oppref,
			'obref'      => $obref,
			'ip'         => isset($s['HTTP_CF_CONNECTING_IP']) ? (string)$s['HTTP_CF_CONNECTING_IP'] : (isset($s['REMOTE_ADDR']) ? (string)$s['REMOTE_ADDR'] : ''),
			'user_agent' => isset($s['HTTP_USER_AGENT']) ? (string)$s['HTTP_USER_AGENT'] : '',
			'source_url' => isset($s['HTTP_REFERER']) ? (string)$s['HTTP_REFERER'] : '',
		));
	}

	/** Event model/checkout/order/addOrderHistory/after: send the confirmed order to the Conversions API. */
	public function addOrderHistoryAfter(&$route = "", &$args = array(), &$output = null) {
		if (empty($args[0]) || empty($args[1])) {
			return;
		}
		$this->load->model('extension/analytics/oaiq_chatgpt_pixel');
		$m = $this->model_extension_analytics_oaiq_chatgpt_pixel;
		if (!$m->cfg('status') || !$m->cfg('capi_status')) {
			return;
		}

		// Send after the page is delivered, so a slow API never holds up the checkout.
		if (!self::$queue) {
			register_shutdown_function(function () use ($m) {
				$finished = false;
				if (function_exists('fastcgi_finish_request')) {
					$finished = fastcgi_finish_request();
				} elseif (function_exists('litespeed_finish_request')) {
					$finished = litespeed_finish_request();
				}
				ignore_user_abort(true);
				foreach (self::$queue as $order_id) {
					$m->sendOrder($order_id);
				}
				if ($finished) {
					$m->retryUnsent($order_id);
				}
			});
		}
		self::$queue[(int)$args[0]] = (int)$args[0];
	}
}
