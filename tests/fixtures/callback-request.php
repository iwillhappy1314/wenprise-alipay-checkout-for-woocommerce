<?php
/**
 * 回调测试子进程：只替换 WordPress 和远程 SDK 边界，直接执行插件回调。
 *
 * @package Wenprise_Alipay_Checkout_For_Woocommerce
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );

$scenario = json_decode( $argv[1], true, 512, JSON_THROW_ON_ERROR );
$response = [ 'status' => 200, 'body' => '', 'location' => '', 'order_lookups' => 0, 'trade_queries' => 0, 'completed_orders' => 0 ];

/**
 * 提供回调需要的订单数据，不读取真实数据库。
 */
class WC_Order {
	/** 返回测试订单 ID。 */
	public function get_id(): int {
		return 123;
	}

	/** 返回场景指定的支付方式。 */
	public function get_payment_method(): string {
		return $GLOBALS['scenario']['payment_method'] ?? 'wprs-wc-alipay';
	}

	/** 返回用于验证交易金额的订单总额。 */
	public function get_total(): string {
		return '10.00';
	}
}

/**
 * 提供回调所需的 WooCommerce 父类契约。
 */
class WC_Payment_Gateway {
	/** @var string 当前支付方式。 */
	public $id = 'wprs-wc-alipay';

	/** 返回带合成订单凭据的完成页 URL，以检测意外泄露。 */
	public function get_return_url( $order = null ): string {
		return 'https://shop.example/checkout/order-received/123/?key=wc_order_test_secret';
	}

	/** 返回订单金额计算所需的固定汇率。 */
	public function get_option( $key, $default = '' ) {
		return 'exchange_rate' === $key ? 1 : $default;
	}
}

/** 保留合成请求原值，模拟 WordPress 请求解转义。 */
function wp_unslash( $value ) {
	return $value;
}

/** 清理合成请求中的文本字段。 */
function sanitize_text_field( $value ): string {
	return trim( (string) $value );
}

/** 清理合成订单号。 */
function wc_clean( $value ): string {
	return sanitize_text_field( $value );
}

/** 返回模拟订单并记录数据库访问次数。 */
function wc_get_order( $order_id ) {
	++$GLOBALS['response']['order_lookups'];
	return 123 === $order_id ? new WC_Order() : false;
}

/** 编码回调日志数据。 */
function wp_json_encode( $value, $flags = 0 ) {
	return json_encode( $value, $flags );
}

/** 记录回调返回的 HTTP 状态。 */
function status_header( $status ): void {
	$GLOBALS['response']['status'] = $status;
}

/** 记录跳转地址，不向终端发送真实 Header。 */
function wp_safe_redirect( $location, $status = 302 ): bool {
	$GLOBALS['response']['status']   = $status;
	$GLOBALS['response']['location'] = $location;
	return true;
}

/** 返回没有订单凭据的结账页地址。 */
function wc_get_checkout_url(): string {
	return 'https://shop.example/checkout/';
}

/** 返回订单金额显示所需的小数位数。 */
function get_option( $key ) {
	return 'woocommerce_price_num_decimals' === $key ? 2 : null;
}

/** 透传错误翻译文本。 */
function __( $text, $domain = '' ): string {
	return $text;
}

/** 模拟 WordPress HTML 转义。 */
function esc_html( $text ): string {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}

/** 模拟 WooCommerce 错误对象识别。 */
function is_wp_error( $value ): bool {
	return false;
}

/** 将意外错误终止转换为失败的子进程。 */
function wp_die( $message ): void {
	throw new RuntimeException( (string) $message );
}

/**
 * 模拟 SDK 验签结果和查单响应，避免支付网络调用。
 */
class CallbackTestClient {
	/** 返回场景指定的签名结果或模拟 SDK 验签异常。 */
	public function rsaCheckV1( $request_data, $public_key, $sign_type ): bool {
		if ( 'exception' === $request_data['sign'] ) {
			throw new RuntimeException( 'Simulated SDK verification failure.' );
		}
		return 'valid' === $request_data['sign'];
	}

	/** 返回付款成功、未付款或金额不匹配的模拟支付宝交易。 */
	public function execute( $request ) {
		++$GLOBALS['response']['trade_queries'];
		$trade_result = $GLOBALS['scenario']['trade_result'] ?? 'paid';
		return (object) [
			'alipay_trade_query_response' => (object) [
				'code'         => '10000',
				'trade_status' => 'pending' === $trade_result ? 'WAIT_BUYER_PAY' : 'TRADE_SUCCESS',
				'out_trade_no' => 'WC-123',
				'trade_no'     => 'alipay-test-transaction',
				'total_amount' => 'wrong_amount' === $trade_result ? '0.01' : '10.00',
			],
		];
	}
}

require dirname( __DIR__, 2 ) . '/includes/aop/request/AlipayTradeQueryRequest.php';
require dirname( __DIR__, 2 ) . '/src/PaymentGateway.php';

/**
 * 保留真实回调和校验逻辑，仅替换外部 SDK 与订单写入操作。
 */
class CallbackTestGateway extends \Wenprise\Alipay\PaymentGateway {
	/** 返回不连接支付宝的测试客户端。 */
	public function get_gateway() {
		return new CallbackTestClient();
	}

	/** 记录完成订单操作，不向数据库写入。 */
	public function complete_order( WC_Order $order, string $trade_no ) {
		++$GLOBALS['response']['completed_orders'];
	}
}

// 不创建用户和会话：所有场景均按未登录请求执行。
$_SERVER['REQUEST_METHOD'] = $scenario['method'];
$request_data              = [
	'wc-api'       => 'wprs-wc-alipay-' . $scenario['endpoint'],
	'out_trade_no' => $scenario['out_trade_no'] ?? 'WC-123',
];
if ( array_key_exists( 'app_id', $scenario ) ) {
	if ( null !== $scenario['app_id'] ) {
		$request_data['app_id'] = $scenario['app_id'];
	}
} else {
	$request_data['app_id'] = '2021000000000001';
}
if ( 'missing' !== ( $scenario['signature'] ?? 'missing' ) ) {
	$request_data['sign'] = $scenario['signature'];
}
$_GET  = 'GET' === $scenario['method'] ? $request_data : [];
$_POST = 'POST' === $scenario['method'] ? $request_data : [];

$reflection = new ReflectionClass( CallbackTestGateway::class );
$gateway    = $reflection->newInstanceWithoutConstructor();
foreach ( [ 'order_prefix' => 'WC-', 'app_id' => '2021000000000001' ] as $prop_name => $prop_value ) {
	$prop = new ReflectionProperty( \Wenprise\Alipay\PaymentGateway::class, $prop_name );
	if ( PHP_VERSION_ID < 80100 ) {
		$prop->setAccessible( true );
	}
	$prop->setValue( $gateway, $prop_value );
}

ob_start();
register_shutdown_function(
	static function (): void {
		$GLOBALS['response']['body'] = ob_get_clean();
		echo json_encode( $GLOBALS['response'], JSON_THROW_ON_ERROR );
	}
);
$gateway->listen_return_notify();
