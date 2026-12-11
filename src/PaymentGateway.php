<?php

namespace Wenprise\Alipay;

use Wenprise\Alipay\Support\QrcodeGenerator;

/**
 *
 * trade_no | $order->get_transaction_id() :支付宝交易号，和商户订单号不能同时为空
 * out_trade_no | $order_id | $order->get_order_number() | $order->get_id(): 网站交易号
 *
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

/**
 * Gateway class
 */
class PaymentGateway extends \WC_Payment_Gateway {

	/**
	 * @var \WC_Logger Logger 实例
	 */
	public $log = false;

	/**
	 * enabled_f2f
	 */
	public $enabled_f2f = 'no';

	/**
	 * @var string 当面付二维码过期时间，单位为分钟
	 */
	public $f2f_timeout_express = '10';

	/**
	 * @var bool
	 */
	public $is_sandbox_mod = false;

	/**
	 * @var string
	 */
	private $order_prefix = '';

	/**
	 * @var string
	 */
	private $app_id = '';

	/**
	 * @var string
	 */
	private $private_key = '';

	/**
	 * @var string
	 */
	private $alipay_public_key = '';

	/**
	 * @var string
	 */
	private $cert_type;

	/**
	 * @var string
	 */
	private $alipay_cert_public_key_rsa2;

	/**
	 * @var string
	 */
	private $alipay_root_cert;

	/**
	 * @var string
	 */
	private $app_cert_publicKey;

	/**
	 * @var string
	 */
	public $current_currency = '';

	/**
	 * @var bool
	 */
	public $multi_currency_enabled = false;

	/**
	 * @var string
	 */
	public $exchange_rate = '';

	/**
	 * @var bool 日志是否启用
	 */
	public $is_debug_mod = false;

	/**
	 * 网关支持的功能
	 *
	 * @var array
	 */
	public $supports = [ 'products', 'refunds' ];

	/** @var string WC_API for the gateway - 作为回调 url 使用 */
	public $notify_url;

	/**
	 * @var QrcodeGenerator 后端二维码生成器。
	 */
	private $qrcode_generator;

	/**
	 * 初始化支付宝支付网关及其 WooCommerce hooks。
	 *
	 * @param QrcodeGenerator|null $qrcode_generator 可选的二维码生成器，主要用于测试替换。
	 */
	public function __construct( ?QrcodeGenerator $qrcode_generator = null ) {
		$this->qrcode_generator = $qrcode_generator ?: new QrcodeGenerator();

		// 支付方法的全局 ID
		$this->id = WENPRISE_ALIPAY_WOOCOMMERCE_ID;

		// 支付网关页面显示的支付网关标题
		$this->method_title = __( 'Alipay Payment Gateway By Wenprise', 'wenprise-alipay-checkout-for-woocommerce' );

		// 支付网关设置页面显示的支付网关标题
		$this->method_description = __( 'Alipay Payment Gateway for WooCommerce', 'wenprise-alipay-checkout-for-woocommerce' );

		// 被 init_settings() 加载的基础设置
		$this->init_form_fields();

		$this->init_settings();

		// 转换设置为变量以方便使用
		foreach ( $this->settings as $setting_key => $value ) {
			$this->$setting_key = $value;
		}

		// 前端显示的支付网关名称
		$this->title = $this->get_option( 'title' );

		// 支付网关标题
		$this->icon = apply_filters( 'omnipay_alipay_icon', WENPRISE_ALIPAY_ASSETS_URL . 'alipay.svg' );

		$this->supports = [ 'products', 'refunds' ];

		$this->has_fields = false;

		$this->is_debug_mod = 'yes' === $this->get_option( 'is_debug_mod' );

		$this->is_sandbox_mod = 'yes' === $this->get_option( 'is_sandbox_mod' );

		$this->description = $this->get_option( 'description' );

		$this->current_currency = get_option( 'woocommerce_currency' );

		$this->multi_currency_enabled = in_array( 'woocommerce-multilingual/wpml-woocommerce.php', apply_filters( 'active_plugins', get_option( 'active_plugins' ) ), true ) && get_option( 'icl_enable_multi_currency' ) === 'yes';

		$this->exchange_rate = $this->get_option( 'exchange_rate' );

		$this->notify_url = WC()->api_request_url( 'wprs-wc-alipay-notify' );

		// 保存设置
		if ( is_admin() ) {
			add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, [ $this, 'process_admin_options' ] );
		}

		// below is the hook you need for that purpose
		add_action( 'woocommerce_receipt_' . $this->id, [ $this, 'receipt_page' ] );

		// 仪表盘通知
		add_action( 'admin_notices', [ $this, 'requirement_checks' ] );

		// Hooks
		add_action( 'woocommerce_api_wprs-wc-alipay-return', [ $this, 'listen_return_notify' ] );
		add_action( 'woocommerce_api_wprs-wc-alipay-notify', [ $this, 'listen_return_notify' ] );
		add_action( 'woocommerce_api_wprs-wc-query-order', [ $this, 'query_alipay_order' ] );
		add_action( 'woocommerce_api_wprs-wc-refresh-qrcode', [ $this, 'refresh_f2f_qrcode' ] );

	}


	/**
	 * 网关设置
	 */
	public function init_form_fields() {
		$this->form_fields = [
			'enabled'                     => [
				'title'   => __( 'Enable / Disable', 'wenprise-alipay-checkout-for-woocommerce' ),
				'label'   => __( 'Enable this payment gateway', 'wenprise-alipay-checkout-for-woocommerce' ),
				'type'    => 'checkbox',
				'default' => 'no',
			],
			'enabled_f2f'                 => [
				'title'   => __( 'Enable Face2Face Payment', 'wenprise-alipay-checkout-for-woocommerce' ),
				'label'   => __( 'Enable Face2Face Payment on PC', 'wenprise-alipay-checkout-for-woocommerce' ),
				'type'    => 'checkbox',
				'default' => 'no',
			],
			'f2f_timeout_express'         => [
				'title'       => __( 'Face2Face QR Code Timeout (Minutes)', 'wenprise-alipay-checkout-for-woocommerce' ),
				'type'        => 'number',
				'description' => __( 'Set the Face2Face QR code payment timeout in minutes.', 'wenprise-alipay-checkout-for-woocommerce' ),
				'default'     => 10,
				'custom_attributes' => [
					'min'  => 1,
					'step' => 1,
				],
			],
			'is_sandbox_mod'              => [
				'title'       => __( 'Enable Alipay Sandbox Mode', 'wenprise-alipay-checkout-for-woocommerce' ),
				'label'       => __( 'Enable Alipay Sandbox Mode', 'wenprise-alipay-checkout-for-woocommerce' ),
				'type'        => 'checkbox',
				'description' => sprintf( __( 'Alipay sandbox can be used to test payments. Sign up for an account <a target="_blank" href="%s">here</a>', 'wenprise-alipay-checkout-for-woocommerce' ), 'https://open.alipay.com/develop/sandbox/app' ),
				'default'     => 'no',
			],
			'title'                       => [
				'title'   => __( 'Title', 'wenprise-alipay-checkout-for-woocommerce' ),
				'type'    => 'text',
				'default' => __( 'Alipay', 'wenprise-alipay-checkout-for-woocommerce' ),
			],
			'description'                 => [
				'title'   => __( 'Description', 'wenprise-alipay-checkout-for-woocommerce' ),
				'type'    => 'textarea',
				'default' => __( 'Pay securely using Alipay', 'wenprise-alipay-checkout-for-woocommerce' ),
				'css'     => 'max-width:400px;',
			],
			'order_prefix'                => [
				'title'       => __( 'Order Number Prefix', 'wenprise-alipay-checkout-for-woocommerce' ),
				'type'        => 'text',
				'description' => __( 'Only alphabet or number Allowed', 'wenprise-alipay-checkout-for-woocommerce' ),
				'default'     => __( 'WC-', 'wenprise-alipay-checkout-for-woocommerce' ),
			],
			'app_id'                      => [
				'title'       => __( 'App ID', 'wenprise-alipay-checkout-for-woocommerce' ),
				'type'        => 'text',
				'description' => __( 'Enter your Alipay APPID. 开放平台密钥中的"APPID"，授权回调地址：', 'wenprise-alipay-checkout-for-woocommerce' ) . home_url( 'wc-api/wprs-wc-alipay-notify/' ),
			],
			'private_key'                 => [
				'title'       => __( 'Private Key', 'wenprise-alipay-checkout-for-woocommerce' ),
				'type'        => 'textarea',
				'description' => __( 'Enter your App secret key. (rsa_private_key.pem 文件的全部内容，创建订单时使用)', 'wenprise-alipay-checkout-for-woocommerce' ),
				'css'         => 'height:300px',
			],
			'cert_type'                   => [
				'title'       => __( 'signing mode', 'wenprise-alipay-checkout-for-woocommerce' ),
				'type'        => 'select',
				'description' => __( 'Select the signing mode。', 'wenprise-alipay-checkout-for-woocommerce' ),
				'default'     => 'public_key',
				'options'     => [
					'public_key'             => __( 'Public Key', 'wenprise-alipay-checkout-for-woocommerce' ),
					'public_key_certificate' => __( 'Public Key Certificate', 'wenprise-alipay-checkout-for-woocommerce' ),
				],
			],
			'alipay_public_key'           => [
				'title'       => __( 'Alipay Public Key', 'wenprise-alipay-checkout-for-woocommerce' ),
				'type'        => 'textarea',
				'description' => __( 'Enter your Alipay public key.（开放平台密钥中的"支付宝公钥"，验证支付结果时使用）', 'wenprise-alipay-checkout-for-woocommerce' ),
			],
			'alipay_cert_public_key_rsa2' => [
				'title'       => __( 'alipayCertPublicKey_RSA2.crt Path', 'wenprise-alipay-checkout-for-woocommerce' ),
				'type'        => 'text',
				'description' => sprintf( __( 'Enter the absolute path of alipayCertPublicKey_RSA2.crt, this is your website root path: %s', 'wenprise-alipay-checkout-for-woocommerce' ), ABSPATH ),
			],
			'alipay_root_cert'            => [
				'title'       => __( 'alipayRootCert.crt Path', 'wenprise-alipay-checkout-for-woocommerce' ),
				'type'        => 'text',
				'description' => sprintf( __( 'Enter The absolute path of alipayRootCert.crt, this is your website root path: %s', 'wenprise-alipay-checkout-for-woocommerce' ), ABSPATH ),
			],
			'app_cert_publicKey'          => [
				'title'       => __( 'appCertPublicKey.crt Path', 'wenprise-alipay-checkout-for-woocommerce' ),
				'type'        => 'text',
				'description' => sprintf( __( 'Enter The absolute path of appCertPublicKey.crt, this is your website root path: %s', 'wenprise-alipay-checkout-for-woocommerce' ), ABSPATH ),
			],
			'is_debug_mod'                => [
				'title'       => __( 'Debug Mode', 'wenprise-alipay-checkout-for-woocommerce' ),
				'label'       => __( 'Enable debug mod', 'wenprise-alipay-checkout-for-woocommerce' ),
				'type'        => 'checkbox',
				'description' => __( 'If checked, plugin will show program errors in frontend.', 'wenprise-alipay-checkout-for-woocommerce' ),
				'default'     => 'no',
			],
		];

		if ( ! in_array( $this->current_currency, [ 'RMB', 'CNY' ] ) ) {

			$this->form_fields[ 'exchange_rate' ] = [
				'title'       => __( 'Exchange Rate', 'wenprise-alipay-checkout-for-woocommerce' ),
				'type'        => 'text',
				'description' => sprintf( __( 'Please set the %s against Chinese Yuan exchange rate, eg if your currency is US Dollar, then you should enter 6.19',
					'wenprise-alipay-checkout-for-woocommerce' ), $this->current_currency ),
			];

		}
	}


	/**
	 * 管理选项
	 */
	public function admin_options() { ?>

        <h3>
			<?php echo esc_html( ( ! empty( $this->method_title ) ) ? $this->method_title : __( 'Settings', 'wenprise-alipay-checkout-for-woocommerce' ) ); ?>
			<?php wc_back_link( __( 'Return to payments page', 'woocommerce' ), admin_url( 'admin.php?page=wc-settings&tab=checkout' ) ); ?>
        </h3>

		<?php echo ( ! empty( $this->method_description ) ) ? wp_kses_post( wpautop( $this->method_description ) ) : ''; ?>

        <table class="form-table">
		<?php $this->generate_settings_html(); ?>
        </table><?php
	}


	/**
	 * 检查是否满足需求
	 *
	 * @access public
	 * @return void
	 */
	public function requirement_checks() {
		if ( ! $this->exchange_rate && ! in_array( $this->current_currency, [ 'RMB', 'CNY' ] ) ) {
			printf(
				'<div class="error"><p>%s</p></div>',
				wp_kses_post(
					sprintf(
						__( 'Alipay is enabled, but the store currency is ·not set to Chinese Yuan. Please <a href="%1$s">set the %2$s against the Chinese Yuan exchange rate</a>.',
							'wenprise-alipay-checkout-for-woocommerce' ),
						esc_url( admin_url( 'admin.php?page=wc-settings&tab=checkout&section=wprs-wc-alipay#woocommerce_wprs-wc-alipay_exchange_rate' ) ),
						esc_html( $this->current_currency )
					)
				)
			);
		}
	}


	/**
	 * 获取订单号
	 *
	 * @param $order_id
	 *
	 * @return string
	 */
	public function get_order_number( $order_id ): string {
		return $this->order_prefix . ltrim( $order_id, '#' );
	}


	/**
	 * 获取当面付商户订单号
	 *
	 * @param \WC_Order $order 订单对象
	 *
	 * @return string
	 */
	private function get_new_f2f_order_number( \WC_Order $order ): string {
		return $this->get_order_number( $order->get_id() ) . '-' . gmdate( 'YmdHis' ) . '-' . wp_rand( 1000, 9999 );
	}


	/**
	 * 获取当前用于查单的商户订单号
	 *
	 * @param \WC_Order $order 订单对象
	 *
	 * @return string
	 */
	private function get_current_out_trade_no( \WC_Order $order ): string {
		$f2f_out_trade_no = (string) $order->get_meta( 'wprs_wc_alipay_f2f_out_trade_no' );

		if ( $f2f_out_trade_no !== '' ) {
			return $f2f_out_trade_no;
		}

		return $this->get_order_number( $order->get_id() );
	}


	/**
	 * 判断当前支付请求是否来自移动端
	 *
	 * @return bool
	 */
	private function is_mobile_payment_request(): bool {
		if ( wp_is_mobile() ) {
			return true;
		}

		$sec_ch_ua_mobile = isset( $_SERVER[ 'HTTP_SEC_CH_UA_MOBILE' ] ) ? sanitize_text_field( wp_unslash( $_SERVER[ 'HTTP_SEC_CH_UA_MOBILE' ] ) ) : '';

		if ( $sec_ch_ua_mobile === '?1' ) {
			return true;
		}

		$user_agent = isset( $_SERVER[ 'HTTP_USER_AGENT' ] ) ? sanitize_text_field( wp_unslash( $_SERVER[ 'HTTP_USER_AGENT' ] ) ) : '';

		return (bool) preg_match( '/(mobile|android|iphone|ipad|ipod|windows phone|blackberry|mqqbrowser|micromessenger|alipayclient)/i', $user_agent );
	}


	/**
	 * 清理订单中保存的当面付二维码数据
	 *
	 * @param \WC_Order $order 订单对象
	 */
	private function delete_f2f_qrcode_data( \WC_Order $order ) {
		$order->delete_meta_data( 'wprs_wc_alipay_f2f_qrcode' );
		$order->delete_meta_data( 'wprs_wc_alipay_f2f_out_trade_no' );
		$order->delete_meta_data( 'wprs_wc_alipay_f2f_qrcode_created_at' );
		$order->delete_meta_data( 'wprs_wc_alipay_f2f_qrcode_expires_at' );
	}


	/**
	 * 获取支付宝网关地址
	 *
	 * @return string
	 */
	private function get_gateway_url(): string {
		if ( $this->is_sandbox_mod ) {
			$gateway_url = 'https://openapi-sandbox.dl.alipaydev.com/gateway.do';
		} else {
			$gateway_url = 'https://openapi.alipay.com/gateway.do';
		}

		return (string) apply_filters( 'wenprise_alipay_gateway_url', $gateway_url, $this->is_sandbox_mod );
	}


	/**
	 * 校验证书模式所需文件路径
	 *
	 * @return void
	 */
	private function validate_cert_paths() {
		$cert_paths = [
			'alipay_cert_public_key_rsa2' => $this->alipay_cert_public_key_rsa2,
			'alipay_root_cert'            => $this->alipay_root_cert,
			'app_cert_publicKey'          => $this->app_cert_publicKey,
		];

		foreach ( $cert_paths as $field => $path ) {
			if ( ! $path || ! is_readable( $path ) ) {
				throw new \InvalidArgumentException(
					sprintf( __( 'Alipay certificate file is not readable: %s', 'wenprise-alipay-checkout-for-woocommerce' ), $field )
				);
			}
		}
	}


	/**
	 * 检查是否可用
	 *
	 * @return bool
	 */
	public function is_available(): bool {

		$is_available = 'yes' === $this->enabled;

		if ( $this->multi_currency_enabled ) {
			if ( ! $this->exchange_rate && ! in_array( get_woocommerce_currency(), [ 'RMB', 'CNY' ] ) ) {
				$is_available = false;
			}
		} elseif ( ! $this->exchange_rate && ! in_array( $this->current_currency, [ 'RMB', 'CNY' ] ) ) {
			$is_available = false;
		}

		return $is_available;
	}


	/**
	 * 获取支付网关
	 *
	 */
	public function get_gateway() {
		$config = new \AlipayConfig();
		$config->setServerUrl( $this->get_gateway_url() );
		$config->setAppId( $this->app_id );
		$config->setPrivateKey( $this->private_key );
		$config->setSignType( 'RSA2' );
		$config->setCharset( 'UTF-8' );
		$config->setFormat( 'json' );

		if ( $this->cert_type === 'public_key_certificate' ) {
			$this->validate_cert_paths();

			$config->setAlipayPublicCertPath( $this->alipay_cert_public_key_rsa2 );
			$config->setRootCertPath( $this->alipay_root_cert );
			$config->setAppCertPath( $this->app_cert_publicKey );

			return new \AopCertClient( $config );
		}

		$config->setAlipayPublicKey( $this->alipay_public_key );

		return new \AopClient( $config );
	}


	/**
	 * 获取当面付超时时间配置
	 *
	 * @return string
	 */
	private function get_f2f_timeout_express(): string {
		return $this->get_f2f_timeout_minutes() . 'm';
	}


	/**
	 * 获取当面付超时时间分钟数
	 *
	 * @return int
	 */
	private function get_f2f_timeout_minutes(): int {
		$timeout_minutes = absint( $this->get_option( 'f2f_timeout_express', 10 ) );

		if ( $timeout_minutes < 1 ) {
			return 10;
		}

		return $timeout_minutes;
	}


	/**
	 * 将支付宝超时时间转换为秒
	 *
	 * @param string $timeout_express 支付宝超时时间
	 *
	 * @return int
	 */
	private function get_f2f_timeout_seconds( string $timeout_express ): int {
		if ( ! preg_match( '/^([1-9][0-9]*)m$/', $timeout_express, $matches ) ) {
			return 10 * MINUTE_IN_SECONDS;
		}

		return (int) $matches[1] * MINUTE_IN_SECONDS;
	}


	/**
	 * 保存当面付二维码和过期时间
	 *
	 * @param \WC_Order $order          订单对象
	 * @param string    $qrcode         二维码链接
	 * @param string    $out_trade_no   商户订单号
	 * @param string    $timeout_express 支付宝超时时间
	 *
	 * @return int
	 */
	private function save_f2f_qrcode( \WC_Order $order, string $qrcode, string $out_trade_no, string $timeout_express ): int {
		$created_at = time();
		$expires_at = $created_at + $this->get_f2f_timeout_seconds( $timeout_express );

		$order->update_meta_data( 'wprs_wc_alipay_f2f_qrcode', $qrcode );
		$order->update_meta_data( 'wprs_wc_alipay_f2f_out_trade_no', $out_trade_no );
		$order->update_meta_data( 'wprs_wc_alipay_f2f_qrcode_created_at', $created_at );
		$order->update_meta_data( 'wprs_wc_alipay_f2f_qrcode_expires_at', $expires_at );
		$order->save();

		return $expires_at;
	}


	/**
	 * 预创建当面付二维码
	 *
	 * @param \WC_Order $order 订单对象
	 *
	 * @return array
	 * @throws \Throwable 支付宝接口或响应异常。
	 */
	private function precreate_f2f_qrcode( \WC_Order $order ): array {
		$gateway          = $this->get_gateway();
		$order_no         = $this->get_new_f2f_order_number( $order );
		$display_order_no = $this->get_order_number( $order->get_id() );
		$timeout_express  = $this->get_f2f_timeout_express();

		$biz_content = apply_filters(
			'woocommerce_wenprise_alipay_args',
			[
				'out_trade_no'    => $order_no,
				'subject'         => sprintf( __( 'Pay for order %1$s at %2$s', 'wenprise-alipay-checkout-for-woocommerce' ), $display_order_no, get_bloginfo( 'name' ) ),
				'body'            => sprintf( __( 'Pay for order %1$s at %2$s', 'wenprise-alipay-checkout-for-woocommerce' ), $display_order_no, get_bloginfo( 'name' ) ),
				'total_amount'    => $this->get_alipay_order_amount( $order ),
				'show_url'        => $order->get_checkout_payment_url(),
				'product_code'    => 'FACE_TO_FACE_PAYMENT',
				'timeout_express' => $timeout_express,
			]
		);

		$request = new \AlipayTradePrecreateRequest();
		$request->setNotifyUrl( $this->notify_url );
		$request->setReturnUrl( WC()->api_request_url( 'wprs-wc-alipay-return' ) );
		$request->setBizContent( json_encode( $biz_content ) );

		$f2f_response = $gateway->execute( $request );

		if ( ! is_object( $f2f_response ) || empty( $f2f_response->alipay_trade_precreate_response ) ) {
			throw new \UnexpectedValueException( __( 'Alipay returned an invalid QR code response.', 'wenprise-alipay-checkout-for-woocommerce' ) );
		}

		$f2f_result = $f2f_response->alipay_trade_precreate_response;

		if ( empty( $f2f_result->code ) || $f2f_result->code !== '10000' || empty( $f2f_result->qr_code ) ) {
			$error = trim( ( $f2f_result->code ?? '' ) . ':' . ( $f2f_result->sub_msg ?? $f2f_result->msg ?? '' ), ':' );
			throw new \UnexpectedValueException( $error ?: __( 'Failed to create Alipay QR code.', 'wenprise-alipay-checkout-for-woocommerce' ) );
		}

		$expires_at = $this->save_f2f_qrcode( $order, $f2f_result->qr_code, $order_no, $timeout_express );

		return [
			'qrcode'     => $f2f_result->qr_code,
			'expires_at' => $expires_at,
			'out_trade_no' => $order_no,
		];
	}


	/**
	 * WooCommerce 支付处理 function/method.
	 *
	 * @inheritdoc
	 *
	 * @param int $order_id
	 */
	public function process_payment( $order_id ) {
		$order    = wc_get_order( $order_id );
		$order_no = $this->get_order_number( $order_id );
		$total    = $this->get_order_total();

		$exchange_rate = (float) $this->get_option( 'exchange_rate' );
		if ( $exchange_rate <= 0 ) {
			$exchange_rate = 1;
		}

		$total = round( $total * $exchange_rate, get_option( 'woocommerce_price_num_decimals' ) );
		$total = number_format( $total, get_option( 'woocommerce_price_num_decimals' ), '.', '' );

		do_action( 'wenprise_woocommerce_alipay_before_process_payment' );

		$biz_content = apply_filters( 'woocommerce_wenprise_alipay_args',
			[
				'out_trade_no' => $order_no,
				'subject'      => sprintf( __( 'Pay for order %1$s at %2$s', 'wenprise-alipay-checkout-for-woocommerce' ), $order_no, get_bloginfo( 'name' ) ),
				'body'         => sprintf( __( 'Pay for order %1$s at %2$s', 'wenprise-alipay-checkout-for-woocommerce' ), $order_no, get_bloginfo( 'name' ) ),
				'total_amount' => $total,
				'show_url'     => $order->get_checkout_payment_url(),
			]
		);

		/**
		 * 不同的支付产品，主要是 product_code 和 Request 类不同
		 */
		$is_mobile_payment = $this->is_mobile_payment_request();
		$is_f2f_payment    = ! $is_mobile_payment && $this->enabled_f2f === 'yes';

		if ( $is_f2f_payment ) {
			try {
				$this->precreate_f2f_qrcode( $order );
				$order->delete_meta_data( '_gateway_payment_url' );
				$order->update_meta_data( 'wprs_wc_alipay_payment_product', 'f2f' );
				$order->save();

				return [
					'result'   => 'success',
					'redirect' => $order->get_checkout_payment_url( true ),
				];
			} catch ( \Throwable $exception ) {
				$this->log( $exception->getMessage() );

				$error = $this->is_debug_mod
					? $exception->getMessage()
					: __( 'Failed to create Alipay QR code, please try again.', 'wenprise-alipay-checkout-for-woocommerce' );

				wc_add_notice( $error, 'error' );

				return [
					'result'   => 'failure',
					'messages' => $error,
				];
			}
		}

		if ( $is_mobile_payment ) {
			// https://opendocs.alipay.com/open/29ae8cb6_alipay.trade.wap.pay?pathHash=1ef587fd&ref=api&scene=21
			$biz_content[ 'product_code' ] = 'QUICK_WAP_WAY';

			$request = new \AlipayTradeWapPayRequest();

		} else {
			// https://opendocs.alipay.com/open/59da99d0_alipay.trade.page.pay?pathHash=e26b497f&ref=api&scene=22
			$biz_content[ 'product_code' ] = 'FAST_INSTANT_TRADE_PAY';

			$request = new \AlipayTradePagePayRequest();
		}

		$request->setNotifyUrl( $this->notify_url );
		$request->setReturnUrl( WC()->api_request_url( 'wprs-wc-alipay-return' ) );
		$request->setBizContent( json_encode( $biz_content ) );

		try {
			$gateway  = $this->get_gateway();
			$response = $gateway->pageExecute( $request, 'GET' );

			if ( $response ) {
				$order->update_meta_data( '_gateway_payment_url', $response );
				$order->update_meta_data( 'wprs_wc_alipay_payment_product', $is_mobile_payment ? 'wap' : 'page' );
				$this->delete_f2f_qrcode_data( $order );
				$order->save();

				// 生成订单后清空购物车，以免订单重复
				WC()->cart->empty_cart();

				do_action( 'woocommerce_wenprise_alipay_before_payment_redirect', $response );

				return [
					'result'      => 'success',
					'redirect'    => $is_mobile_payment ? $response : $order->get_checkout_payment_url( true ),
					'payment_url' => $response,
				];
			} else {
				if ( $this->is_debug_mod ) {
					$error = $this->get_error_message( $response );

					$this->log( $error );
					wc_add_notice( $error, 'error' );
				}

				return [
					'result'   => 'failure',
					'messages' => $this->get_error_message( $response ),
				];
			}

		} catch ( \Throwable $e ) {

			if ( $this->is_debug_mod ) {
				$error = $this->get_error_message( $e->getMessage() );
			} else {
				$error = __( 'Failed to send order to Alipay, please contact us.', 'wenprise-alipay-checkout-for-woocommerce' );
			}

			$this->log( $error );
			wc_add_notice( $error, 'error' );

			return [
				'result'   => 'failure',
				'messages' => $error,
			];
		}

	}


	/**
	 * 订单支付页面
	 *
	 * @param $order_id
	 *
	 */
	public function receipt_page( $order_id ) {
		$order = wc_get_order( $order_id );

		if ( ! $order instanceof \WC_Order ) {
			return;
		}

		$code_url         = $order->get_meta( 'wprs_wc_alipay_f2f_qrcode' );
		$payment_url      = $order->get_meta( '_gateway_payment_url' );
		$payment_product  = $order->get_meta( 'wprs_wc_alipay_payment_product' );
		$is_f2f_receipt   = $this->enabled_f2f === 'yes' && $payment_product === 'f2f' && $code_url;
		$expires_at       = (int) $order->get_meta( 'wprs_wc_alipay_f2f_qrcode_expires_at' );
		$qrcode_image     = '';
		$qrcode_has_error = false;

		if ( $is_f2f_receipt ) {
			try {
				$qrcode_image = $this->qrcode_generator->generate_data_uri( (string) $code_url );
			} catch ( \Throwable $exception ) {
				$qrcode_has_error = true;
				$this->log( '支付宝二维码图片生成失败：' . $exception->getMessage() );
			}
		}
		?>

	        <div id="js-alipay-confirm-modal" data-order_id="<?= esc_attr( $order_id ); ?>" data-order_key="<?= esc_attr( $order->get_order_key() ); ?>" data-expires_at="<?= esc_attr( $expires_at ); ?>" class="rs-confirm-modal">
	            <div class="rs-payment-box">

					<?php if ( $is_f2f_receipt ) : ?>

	                    <div class="wprs-qrcode-layout">
		                    <div class="wprs-qrcode-main">
			                    <div class="wprs-qrcode">
				                    <div class="wprs-qrcode__code-slot">
					                    <div id="js-alipay-qrcode-loading" class="wprs-qrcode__loading" style="display:none;">
						                    <span class="wprs-qrcode__spinner"></span>
					                    </div>
					                    <img
						                    id="wprs_wc_alipay_f2f_qrcode"
						                    class="wprs-qrcode__image"
						                    <?php if ( $qrcode_image ) : ?>src="<?= esc_attr( $qrcode_image ); ?>"<?php endif; ?>
						                    width="256"
						                    height="256"
						                    alt="<?= esc_attr__( 'Alipay payment QR code', 'wenprise-alipay-checkout-for-woocommerce' ); ?>"
					                    >
					                    <div id="js-alipay-qrcode-expired" class="wprs-qrcode__overlay" style="<?= $qrcode_has_error ? 'display:flex;' : 'display:none;'; ?>">
						                    <button type="button" id="js-alipay-refresh-qrcode" class="button alt rswc-button">
							                    <?= esc_html__( 'Refresh QR code', 'wenprise-alipay-checkout-for-woocommerce' ); ?>
						                    </button>
					                    </div>
				                    </div>
				                    <div class="wprs-qrcode-status <?= $qrcode_has_error ? 'is-expired' : 'is-ready'; ?>">
					                    <p id="js-alipay-qrcode-countdown" class="rs-qrcode-countdown">
						                    <?= $qrcode_has_error
							                    ? esc_html__( 'Failed to generate the QR code. Please refresh it.', 'wenprise-alipay-checkout-for-woocommerce' )
							                    : esc_html__( 'Please scan the QR code with Alipay.', 'wenprise-alipay-checkout-for-woocommerce' ); ?>
					                    </p>
				                    </div>
			                    </div>
		                    </div>

		                    <img
			                    class="wprs-qrcode-guide-image"
			                    src="<?= esc_url( WENPRISE_ALIPAY_URL . '/frontend/alipay-scan-guide.png' ); ?>"
			                    alt="<?= esc_attr__( 'Open Alipay, tap Scan, scan the QR code, and confirm payment.', 'wenprise-alipay-checkout-for-woocommerce' ); ?>"
		                    >
	                    </div>

					<?php else: ?>

                    <div class="rs-instruction-box">
                        <svg t="1682582744808" viewBox="0 0 1024 1024" xmlns="http://www.w3.org/2000/svg" p-id="6584" width="64" height="64">
                            <path d="M512 960C264.577 960 64 759.424 64 512S264.577 64 512 64s448 200.576 448 448-200.577 448-448 448z m246.632-610.632c-12.491-12.491-32.742-12.491-45.233 0L456 606.767 310.601 461.368c-12.491-12.491-32.742-12.491-45.233 0s-12.491 32.742 0 45.233l167.703 167.703c0.104 0.107 0.191 0.223 0.297 0.328 6.249 6.249 14.441 9.372 22.632 9.368 8.191 0.004 16.383-3.118 22.632-9.368 0.106-0.105 0.193-0.222 0.297-0.328l279.703-279.703c12.491-12.491 12.491-32.742 0-45.233z"
                                  p-id="6585" fill="#16a34a"></path>
                        </svg>

                        <div class="rs-instruction-box__title"><?= esc_html__( 'Successfully submitted order!', 'wenprise-alipay-checkout-for-woocommerce' ); ?></div>

                        <p><?= esc_html__( 'Please verify the payment information above and click the button below to pay via Alipay.', 'wenprise-alipay-checkout-for-woocommerce' ); ?></p>
                    </div>

                    <div class="rs-flex rs-justify-center rs-mt-4 rs-action-block">
	                        <a target="_blank" class="button alt rs-flex rs-payment-url rswc-button" href="<?= esc_url( $payment_url ); ?>">
                            <svg t="1682581409962" class="icon" viewBox="0 0 1024 1024" xmlns="http://www.w3.org/2000/svg" p-id="2628" width="24" height="24">
                                <path d="M789 610.3c-38.7-12.9-90.7-32.7-148.5-53.6 34.8-60.3 62.5-129 80.7-203.6H530.5v-68.6h233.6v-38.3H530.5V132h-95.4c-16.7 0-16.7 16.5-16.7 16.5v97.8H182.2v38.3h236.3v68.6H223.4v38.3h378.4a667.18 667.18 0 0 1-54.5 132.9c-122.8-40.4-253.8-73.2-336.1-53-52.6 13-86.5 36.1-106.5 60.3-91.4 111-25.9 279.6 167.2 279.6C386 811.2 496 747.6 581.2 643 708.3 704 960 808.7 960 808.7V659.4s-31.6-2.5-171-49.1zM253.9 746.6c-150.5 0-195-118.3-120.6-183.1 24.8-21.9 70.2-32.6 94.4-35 89.4-8.8 172.2 25.2 269.9 72.8-68.8 89.5-156.3 145.3-243.7 145.3z"
                                      p-id="2629" fill="#ffffff"></path>
                            </svg>
							<?= esc_html__( 'pay via Alipay', 'wenprise-alipay-checkout-for-woocommerce' ); ?>
                        </a>
                        <a href="#" id="js-alipay-fail" class="button rswc-button rs-flex alt2 rs-ml-4">
							<?= esc_html__( 'Check payment results', 'wenprise-alipay-checkout-for-woocommerce' ); ?>
                        </a>
                    </div>

				<?php endif; ?>

            </div>
        </div>

		<?php
	}


	/**
	 * 根据支付宝商户订单号获取 WooCommerce 订单
	 *
	 * @param string $out_trade_no 支付宝商户订单号
	 *
	 * @return \WC_Order|false
	 */
	private function get_order_by_out_trade_no( string $out_trade_no ) {
		if ( ! empty( $this->order_prefix ) && strpos( $out_trade_no, $this->order_prefix ) !== 0 ) {
			return false;
		}

		$order_id_part = ! empty( $this->order_prefix ) ? str_replace( $this->order_prefix, '', $out_trade_no ) : $out_trade_no;
		$order_id      = (int) strtok( $order_id_part, '-' );
		$order    = wc_get_order( $order_id );

		if ( ! $order instanceof \WC_Order ) {
			return false;
		}

		$base_order_no = $this->get_order_number( $order->get_id() );
		if ( $base_order_no !== $out_trade_no && strpos( $out_trade_no, $base_order_no . '-' ) !== 0 ) {
			return false;
		}

		return $order;
	}


	/**
	 * 获取订单支付宝应付金额
	 *
	 * @param \WC_Order $order 订单对象
	 *
	 * @return string
	 */
	private function get_alipay_order_amount( \WC_Order $order ): string {
		$exchange_rate = (float) $this->get_option( 'exchange_rate' );
		if ( $exchange_rate <= 0 ) {
			$exchange_rate = 1;
		}

		$total = round( (float) $order->get_total() * $exchange_rate, get_option( 'woocommerce_price_num_decimals' ) );

		return number_format( $total, get_option( 'woocommerce_price_num_decimals' ), '.', '' );
	}


	/**
	 * 获取支付宝响应对象属性
	 *
	 * @param object $result       支付宝响应对象
	 * @param string $property_key 属性名称
	 *
	 * @return mixed|null
	 */
	private function get_response_property( $result, string $property_key ) {
		if ( is_object( $result ) && property_exists( $result, $property_key ) ) {
			return $result->$property_key;
		}

		return null;
	}


	/**
	 * 判断支付宝交易状态是否已支付
	 *
	 * @param object $result 支付宝响应对象
	 *
	 * @return bool
	 */
	private function is_paid_trade_status( $result ): bool {
		return in_array( $this->get_response_property( $result, 'trade_status' ), [ 'TRADE_SUCCESS', 'TRADE_FINISHED' ], true );
	}


	/**
	 * 校验支付宝查询结果是否匹配当前订单
	 *
	 * @param \WC_Order $order        订单对象
	 * @param object    $result       支付宝响应对象
	 * @param string    $out_trade_no 商户订单号
	 *
	 * @return bool
	 */
	private function is_valid_paid_result_for_order( \WC_Order $order, $result, string $out_trade_no ): bool {
		if ( $order->get_payment_method() !== $this->id ) {
			return false;
		}

		if ( $this->get_response_property( $result, 'code' ) !== '10000' || ! $this->is_paid_trade_status( $result ) ) {
			return false;
		}

		$result_out_trade_no = (string) $this->get_response_property( $result, 'out_trade_no' );
		if ( $result_out_trade_no === '' || $result_out_trade_no !== $out_trade_no ) {
			return false;
		}

		if ( (string) $this->get_response_property( $result, 'trade_no' ) === '' ) {
			return false;
		}

		$total_amount = $this->get_response_property( $result, 'total_amount' );
		if ( $total_amount === null ) {
			return false;
		}

		if ( abs( (float) $total_amount - (float) $this->get_alipay_order_amount( $order ) ) >= 0.01 ) {
			return false;
		}

		$response_app_id = $this->get_response_property( $result, 'app_id' );
		if ( $response_app_id !== null && (string) $response_app_id !== (string) $this->app_id ) {
			return false;
		}

		return true;
	}


	/**
	 * 校验主动查单请求是否可访问订单
	 *
	 * @param \WC_Order $order     订单对象
	 * @param string    $order_key 订单 key
	 *
	 * @return bool
	 */
	private function can_query_order( \WC_Order $order, string $order_key ): bool {
		if ( $order->get_payment_method() !== $this->id ) {
			return false;
		}

		if ( ! hash_equals( $order->get_order_key(), $order_key ) ) {
			return false;
		}

		$customer_id = (int) $order->get_customer_id();
		if ( $customer_id > 0 && ! current_user_can( 'manage_woocommerce' ) && get_current_user_id() !== $customer_id ) {
			return false;
		}

		return true;
	}


	/**
	 * 校验前端订单操作请求 Nonce
	 */
	private function verify_order_action_nonce() {
		$nonce = isset( $_POST[ 'nonce' ] ) ? sanitize_text_field( wp_unslash( $_POST[ 'nonce' ] ) ) : '';

		if ( ! wp_verify_nonce( $nonce, 'wprs_wc_alipay_order_action' ) ) {
			wp_send_json_error( __( 'Invalid request.', 'wenprise-alipay-checkout-for-woocommerce' ), 403 );
		}
	}


	/**
	 * 主动查询支付宝交易结果
	 *
	 * @param string $out_trade_no 商户订单号
	 *
	 * @return object 支付宝查单响应对象
	 * @throws \UnexpectedValueException 支付宝响应异常
	 */
	private function query_alipay_trade_result( string $out_trade_no ) {
		$gateway = $this->get_gateway();
		$request = new \AlipayTradeQueryRequest();

		$request->setBizContent( json_encode( [ 'out_trade_no' => $out_trade_no ], JSON_UNESCAPED_UNICODE ) );

		$response = $gateway->execute( $request );

		if ( ! is_object( $response ) || empty( $response->alipay_trade_query_response ) ) {
			throw new \UnexpectedValueException( $this->get_error_message( $response ) );
		}

		return $response->alipay_trade_query_response;
	}


	/**
	 * 查询当前支付宝交易，已支付时完成 WooCommerce 订单
	 *
	 * @param \WC_Order $order        订单对象
	 * @param string    $out_trade_no 商户订单号
	 *
	 * @return bool 是否已经完成支付
	 * @throws \UnexpectedValueException 支付宝响应异常
	 */
	private function complete_order_if_alipay_trade_paid( \WC_Order $order, string $out_trade_no ): bool {
		$result = $this->query_alipay_trade_result( $out_trade_no );

		if ( ! $this->is_valid_paid_result_for_order( $order, $result, $out_trade_no ) ) {
			return false;
		}

		$this->complete_order( $order, $result->trade_no );

		return true;
	}


	/**
	 * 关闭当面付旧交易，避免刷新二维码后出现多个可支付交易
	 *
	 * @param string $out_trade_no 商户订单号
	 *
	 * @throws \UnexpectedValueException 旧交易关闭失败
	 */
	private function close_f2f_trade( string $out_trade_no ) {
		$gateway = $this->get_gateway();
		$request = new \AlipayTradeCloseRequest();

		$request->setBizContent( json_encode( [ 'out_trade_no' => $out_trade_no ], JSON_UNESCAPED_UNICODE ) );

		$response = $gateway->execute( $request );

		if ( ! is_object( $response ) || empty( $response->alipay_trade_close_response ) ) {
			throw new \UnexpectedValueException( $this->get_error_message( $response ) );
		}

		$result   = $response->alipay_trade_close_response;
		$code     = (string) $this->get_response_property( $result, 'code' );
		$sub_code = (string) $this->get_response_property( $result, 'sub_code' );

		if ( $code === '10000' || $sub_code === 'ACQ.TRADE_NOT_EXIST' ) {
			return;
		}

		$message = (string) $this->get_response_property( $result, 'sub_msg' );

		if ( $message === '' ) {
			$message = (string) $this->get_response_property( $result, 'msg' );
		}

		throw new \UnexpectedValueException( $message ?: __( 'Failed to close the previous Alipay QR code.', 'wenprise-alipay-checkout-for-woocommerce' ) );
	}


	/**
	 * 获取支付宝回调参数
	 *
	 * @return array
	 */
	private function get_alipay_request_data(): array {
		$request_method = isset( $_SERVER[ 'REQUEST_METHOD' ] ) ? sanitize_text_field( wp_unslash( $_SERVER[ 'REQUEST_METHOD' ] ) ) : '';
		$request_data   = $request_method === 'POST' ? wp_unslash( $_POST ) : wp_unslash( $_GET );

		unset( $request_data[ 'wc-api' ] );

		return is_array( $request_data ) ? $request_data : [];
	}


	/**
	 * 获取支付宝同步返回失败时的订单兜底跳转地址
	 *
	 * @param \WC_Order $order 订单对象
	 *
	 * @return string
	 */
	private function get_order_return_fallback_url( \WC_Order $order ): string {
		return $this->get_return_url( $order );
	}


	/**
	 * 校验支付宝同步返回或服务端通知签名
	 *
	 * @param array $request_data 请求数据
	 *
	 * @return bool
	 */
	private function verify_alipay_request( array $request_data ): bool {
		if ( empty( $request_data[ 'sign' ] ) || ! is_string( $request_data[ 'sign' ] ) ) {
			return false;
		}

		// 拒绝包含非标量值的请求，避免 PHP 8 在 SDK 验签拼接时抛出 TypeError。
		foreach ( $request_data as $value ) {
			if ( null !== $value && ! is_scalar( $value ) ) {
				return false;
			}
		}

		// 校验回调所属应用 ID，防止使用其他支付宝应用的合法签名跨应用重放。
		$expected_app_id = trim( (string) $this->app_id );
		$callback_app_id = '';
		if ( isset( $request_data[ 'app_id' ] ) ) {
			$callback_app_id = trim( (string) $request_data[ 'app_id' ] );
		} elseif ( isset( $request_data[ 'auth_app_id' ] ) ) {
			$callback_app_id = trim( (string) $request_data[ 'auth_app_id' ] );
		}

		if ( $expected_app_id === '' || $callback_app_id === '' || ! hash_equals( $expected_app_id, $callback_app_id ) ) {
			return false;
		}

		try {
			$gateway = $this->get_gateway();

			return (bool) $gateway->rsaCheckV1( $request_data, $this->alipay_public_key, 'RSA2' );
		} catch ( \Throwable $e ) {
			$this->log( 'Alipay signature verification exception: ' . $e->getMessage() );

			return false;
		}
	}


	/**
	 * 监听支付网关同步返回信息
	 * 处理支付接口异步返回的信息
	 */
	public function listen_return_notify() {

		$request_method = (string) ( $_SERVER[ 'REQUEST_METHOD' ] ?? '' );
		$request_data   = $this->get_alipay_request_data();

		$this->log( 'Alipay notify/return request data: ' . wp_json_encode( $request_data, JSON_UNESCAPED_UNICODE ) );

		// 必须在读取订单和生成含 order key 的跳转地址前完成验签。
		if ( ! $this->verify_alipay_request( $request_data ) ) {
			$this->log( 'Alipay signature verification failed.' );

			if ( $request_method !== 'POST' ) {
				status_header( 403 );
			}

			echo 'fail';
			exit;
		}

		if ( ! empty( $request_data[ 'out_trade_no' ] ) && is_string( $request_data[ 'out_trade_no' ] ) ) {

			$out_trade_no = wc_clean( $request_data[ 'out_trade_no' ] );
			$order        = $this->get_order_by_out_trade_no( $out_trade_no );

			if ( ! $order instanceof \WC_Order ) {
				$this->log( 'Order not found for out_trade_no: ' . $out_trade_no );

				if ( $request_method === 'POST' ) {
					echo 'fail';
					exit;
				}

				wp_safe_redirect( wc_get_checkout_url() );
				exit;
			}

			if ( $order->get_payment_method() !== $this->id ) {
				$this->log( 'Order payment method mismatch for out_trade_no: ' . $out_trade_no );

				if ( $request_method === 'POST' ) {
					echo 'fail';
					exit;
				}

				wp_safe_redirect( wc_get_checkout_url() );
				exit;
			}

			$biz_content = [
				'out_trade_no' => $out_trade_no,
			];

			$gateway = $this->get_gateway();

			$request = new \AlipayTradeQueryRequest();
			$request->setBizContent( json_encode( $biz_content, JSON_UNESCAPED_UNICODE ) );

			try {
				$response = $gateway->execute( $request );
                $this->log( 'Alipay query response: ' . wp_json_encode( $response, JSON_UNESCAPED_UNICODE ) );

				if ( ! is_object( $response ) || empty( $response->alipay_trade_query_response ) ) {
					throw new \UnexpectedValueException( $this->get_error_message( $response ) );
				}

				$result   = $response->alipay_trade_query_response;

				if ( $this->is_valid_paid_result_for_order( $order, $result, $out_trade_no ) ) {
                    $this->log( 'Alipay payment verified successfully for order: ' . $order->get_id() );
					$this->complete_order( $order, $result->trade_no );

					if ( $request_method === 'POST' ) {
						echo 'success';
						exit;
					} else {
						wp_safe_redirect( $this->get_return_url( $order ) );
						exit;
					}
				} else {
					if ( $request_method === 'POST' ) {
						echo 'fail';
						exit;
					} else {
						$error = $this->get_error_message( $response );
                        $this->log( $error );

						wp_safe_redirect( $this->get_order_return_fallback_url( $order ) );
						exit;
					}
				}
			} catch ( \Throwable $e ) {
				if ( $this->is_debug_mod ) {
					$error = $e->getMessage();
				} else {
					$error = __( 'Failed to process order, please contact us.', 'wenprise-alipay-checkout-for-woocommerce' );
				}

                $this->log( $error );
				wp_die( esc_html( $error ) );
			}
		}

		if ( $request_method !== 'POST' ) {
			status_header( 400 );
		}

		echo 'fail';
		exit;

	}


	/**
	 * 主动查询支付宝订单支付状态
	 *
	 * https://docs.open.alipay.com/api_1/alipay.trade.query
	 */
	public function query_alipay_order() {
		$this->verify_order_action_nonce();

		$order_id  = isset( $_POST[ 'order_id' ] ) ? absint( wp_unslash( $_POST[ 'order_id' ] ) ) : 0;
		$order_key = isset( $_POST[ 'order_key' ] ) && is_string( $_POST[ 'order_key' ] ) ? wc_clean( wp_unslash( $_POST[ 'order_key' ] ) ) : '';

		if ( ! $order_id ) {
			wp_send_json_error( __( 'Invalid order.', 'wenprise-alipay-checkout-for-woocommerce' ) );
		}

		$order = wc_get_order( $order_id );

		if ( ! $order instanceof \WC_Order || ! $this->can_query_order( $order, $order_key ) ) {
			wp_send_json_error( __( 'You are not allowed to query this order.', 'wenprise-alipay-checkout-for-woocommerce' ) );
		}

		$out_trade_no = $this->get_current_out_trade_no( $order );

		try {
			if ( $this->complete_order_if_alipay_trade_paid( $order, $out_trade_no ) ) {

				// 支付成功后，返回订单已收到 URL，前端收到后会自动跳转
				wp_send_json_success( [
						'url'     => $order->get_checkout_order_received_url(),
						'message' => 'Payment successful',
					]
				);
			} else {
				// 支付未完成时保持当前页面轮询，不跳转回支付页
				wp_send_json_error( [
					'message' => __( 'Alipay payment has not completed yet.', 'wenprise-alipay-checkout-for-woocommerce' ),
				] );
			}

		} catch ( \Exception $e ) {
			if ( $this->is_debug_mod ) {
				$error = $e->getMessage();
			} else {
				$error = __( 'Failed to send query order request, please contact us.', 'wenprise-alipay-checkout-for-woocommerce' );
			}

			wp_send_json_error( $error );
		}

	}


	/**
	 * 重新生成当面付二维码
	 */
	public function refresh_f2f_qrcode() {
		$this->verify_order_action_nonce();

		$order_id  = isset( $_POST[ 'order_id' ] ) ? absint( wp_unslash( $_POST[ 'order_id' ] ) ) : 0;
		$order_key = isset( $_POST[ 'order_key' ] ) && is_string( $_POST[ 'order_key' ] ) ? wc_clean( wp_unslash( $_POST[ 'order_key' ] ) ) : '';

		if ( ! $order_id ) {
			wp_send_json_error( __( 'Invalid order.', 'wenprise-alipay-checkout-for-woocommerce' ) );
		}

		$order = wc_get_order( $order_id );

		if ( ! $order instanceof \WC_Order || ! $this->can_query_order( $order, $order_key ) ) {
			wp_send_json_error( __( 'You are not allowed to refresh this QR code.', 'wenprise-alipay-checkout-for-woocommerce' ) );
		}

		if ( ! $order->needs_payment() ) {
			wp_send_json_error( __( 'This order does not need payment.', 'wenprise-alipay-checkout-for-woocommerce' ) );
		}

		try {
			$out_trade_no = $this->get_current_out_trade_no( $order );

			if ( $this->complete_order_if_alipay_trade_paid( $order, $out_trade_no ) ) {
				wp_send_json_success( [
					'url'     => $order->get_checkout_order_received_url(),
					'message' => __( 'Payment successful', 'wenprise-alipay-checkout-for-woocommerce' ),
				] );
			}

			if ( ! $order->needs_payment() ) {
				wp_send_json_success( [
					'url'     => $order->get_checkout_order_received_url(),
					'message' => __( 'Payment successful', 'wenprise-alipay-checkout-for-woocommerce' ),
				] );
			}

			try {
				$this->close_f2f_trade( $out_trade_no );
			} catch ( \Throwable $e ) {
				if ( $this->complete_order_if_alipay_trade_paid( $order, $out_trade_no ) ) {
					wp_send_json_success( [
						'url'     => $order->get_checkout_order_received_url(),
						'message' => __( 'Payment successful', 'wenprise-alipay-checkout-for-woocommerce' ),
					] );
				}

				throw $e;
			}

			$qrcode_data = $this->precreate_f2f_qrcode( $order );
			$qrcode_image = $this->qrcode_generator->generate_data_uri( $qrcode_data[ 'qrcode' ] );

			wp_send_json_success( [
				'qrcode_image' => $qrcode_image,
				'expires_at'   => $qrcode_data[ 'expires_at' ],
				'out_trade_no' => $qrcode_data[ 'out_trade_no' ],
				'message'      => __( 'QR code refreshed.', 'wenprise-alipay-checkout-for-woocommerce' ),
			] );
		} catch ( \Throwable $e ) {
			$this->log( $e->getMessage() );
			wp_send_json_error( $this->is_debug_mod ? $e->getMessage() : __( 'Failed to refresh Alipay QR code, please try again.', 'wenprise-alipay-checkout-for-woocommerce' ) );
		}
	}


	/**
	 * 处理退款
	 *
	 * If the gateway declares 'refunds' support, this will allow it to refund.
	 * a passed in amount.
	 *
	 * @param int    $order_id Order ID.
	 * @param null   $amount   Refund amount.
	 * @param string $reason   Refund reason.
	 *
	 * @return boolean True or false based on success, or a WP_Error object.
	 */
	public function process_refund( $order_id, $amount = null, $reason = '' ): bool {
		$gateway = $this->get_gateway();
		$order   = wc_get_order( $order_id );

		if ( ! $order instanceof \WC_Order ) {
			return false;
		}

		$total   = $order->get_total();

		$exchange_rate = (float) $this->get_option( 'exchange_rate' );
		if ( $exchange_rate <= 0 ) {
			$exchange_rate = 1;
		}

		$total         = round( $total * $exchange_rate, get_option( 'woocommerce_price_num_decimals' ) );
		$refund_amount = round( $amount * $exchange_rate, get_option( 'woocommerce_price_num_decimals' ) );
		$refund_amount = number_format( $refund_amount, get_option( 'woocommerce_price_num_decimals' ), '.', '' );

		if ( $refund_amount <= 0 || $refund_amount > $total ) {
			return false;
		}

		$trade_no    = (string) $order->get_transaction_id();
		$biz_content = [
			'refund_amount'  => $refund_amount,
			'out_request_no' => gmdate( 'YmdHis' ) . wp_rand( 1000, 9999 ),
		];

		if ( $trade_no !== '' ) {
			$biz_content[ 'trade_no' ] = $trade_no;
		} else {
			$biz_content[ 'out_trade_no' ] = $this->get_current_out_trade_no( $order );
		}

		$request = new \AlipayTradeRefundRequest();

		$request->setBizContent( json_encode( $biz_content, JSON_UNESCAPED_UNICODE ) );

		// 首先调用支付api
		try {
			$response = $gateway->execute( $request );

			if ( is_object( $response ) && ! empty( $response->alipay_trade_refund_response ) ) {
				$refund_result = $response->alipay_trade_refund_response;

				if ( ! empty( $refund_result->code ) && (string) $refund_result->code === '10000' ) {
					$order->add_order_note(
						sprintf( __( 'Refunded %1$s via Alipay', 'wenprise-alipay-checkout-for-woocommerce' ), $refund_result->refund_fee )
					);

					return true;
				} else {
					$error_code = $refund_result->code ?? '';
					$error_msg  = $refund_result->sub_msg ?? ( $refund_result->msg ?? '' );

					$order->add_order_note(
						sprintf( __( 'Failed to refunded %1$s. Error message: %2$s', 'wenprise-alipay-checkout-for-woocommerce' ), $amount, trim( $error_code . ':' . $error_msg, ':' ) )
					);

					$this->log( $response );
				}
			}

		} catch ( \Exception $e ) {
			if ( $this->is_debug_mod ) {
				$error = $e->getMessage();
			} else {
				$error = __( 'Failed to send refund request, please contact us.', 'wenprise-alipay-checkout-for-woocommerce' );
			}

			$this->log( $error );
		}

		return false;
	}


	/**
	 * 完成支付、支付网关验证成功后调用此方法
	 *
	 * @param $order    \WC_Order
	 * @param $trade_no string 支付宝订单号
	 */
	public function complete_order( \WC_Order $order, string $trade_no ) {
		if ( $order->get_status() === 'pending' ) {
			$order->payment_complete( $trade_no );
		}

		$order->delete_meta_data( '_gateway_payment_url' );
		$order->save();
	}


	/**
	 *
	 * @param $response
	 *
	 * @return string
	 */
	public function get_error_message( $response ): string {
		if ( is_wp_error( $response ) ) {
			return $response->get_error_message();
		}

		if ( is_string( $response ) ) {
			return $response;
		}

		if ( ! is_object( $response ) || empty( $response->alipay_trade_query_response ) ) {
			return __( 'Alipay returned an invalid response.', 'wenprise-alipay-checkout-for-woocommerce' );
		}

		$result  = $response->alipay_trade_query_response;
		$message = (string) $this->get_response_property( $result, 'msg' );
		$sub_msg = (string) $this->get_response_property( $result, 'sub_msg' );

		if ( $sub_msg !== '' ) {
			$message .= '：' . $sub_msg;
		}

		if ( $message === '' ) {
			$message = __( 'Alipay payment has not completed yet.', 'wenprise-alipay-checkout-for-woocommerce' );
		}

		if ( $this->is_debug_mod ) {
			$message .= '. Code：' . (string) $this->get_response_property( $result, 'code' ) . '，Message：' . (string) $this->get_response_property( $result, 'sub_code' );
		}

		return $message;
	}


	/**
	 * Logger 辅助功能
	 *
	 * @param $message
	 */
	public function log( $message ) {
		if ( $this->is_debug_mod ) {
			if ( ! ( $this->log ) ) {
				$this->log = new \WC_Logger();
			}
			$this->log->add( 'woocommerce_wprs-wc-alipay', var_export( $message, true ) );
		}
	}

}
