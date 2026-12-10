<?php
/**
 * 独立运行真实回调方法，验证验签失败时不会泄露订单凭据。
 *
 * @package Wenprise_Alipay_Checkout_For_Woocommerce
 */

declare( strict_types=1 );

/**
 * 在独立子进程中执行会调用 exit 的回调，并读取完整响应记录。
 *
 * @param array $scenario 请求场景。
 * @return array 回调响应及副作用。
 */
function run_callback_scenario( array $scenario ): array {
	$process = proc_open(
		[ PHP_BINARY, __DIR__ . '/fixtures/callback-request.php', json_encode( $scenario, JSON_THROW_ON_ERROR ) ],
		[ 1 => [ 'pipe', 'w' ], 2 => [ 'pipe', 'w' ] ],
		$pipes
	);

	if ( ! is_resource( $process ) ) {
		throw new RuntimeException( '无法启动回调测试子进程。' );
	}

	$output = stream_get_contents( $pipes[1] );
	$error  = stream_get_contents( $pipes[2] );
	fclose( $pipes[1] );
	fclose( $pipes[2] );
	$exit_code = proc_close( $process );

	if ( 0 !== $exit_code || '' !== $error ) {
		throw new RuntimeException( "回调测试子进程失败：{$error}\n{$output}" );
	}

	return json_decode( $output, true, 512, JSON_THROW_ON_ERROR );
}

$case_count = 0;
$failures   = [];

foreach ( [ 'notify', 'return' ] as $endpoint ) {
	foreach ( [ 'GET', 'POST' ] as $method ) {
		foreach ( [ 'wprs-wc-alipay', 'cod', 'wprs-wc-wechatpay' ] as $payment_method ) {
			foreach ( [ 'missing', 'invalid', 'exception' ] as $signature ) {
				$scenario = compact( 'endpoint', 'method', 'payment_method', 'signature' );
				$response = run_callback_scenario( $scenario );
				$expected = [
					'status'           => 'POST' === $method ? 200 : 403,
					'body'             => 'fail',
					'location'         => '',
					'order_lookups'    => 0,
					'trade_queries'    => 0,
					'completed_orders' => 0,
				];
				++$case_count;

				if ( $expected !== $response ) {
					$failures[] = json_encode( $scenario ) . ': ' . json_encode( $response );
				}
			}
		}

		// 不存在或缺少订单号时，未验签请求也必须在查单前终止。
		foreach ( [ 'WC-999', '' ] as $out_trade_no ) {
			$response = run_callback_scenario( compact( 'endpoint', 'method', 'out_trade_no' ) );
			$expected = [
				'status'           => 'POST' === $method ? 200 : 403,
				'body'             => 'fail',
				'location'         => '',
				'order_lookups'    => 0,
				'trade_queries'    => 0,
				'completed_orders' => 0,
			];
			++$case_count;
			if ( $expected !== $response ) {
				$failures[] = "{$endpoint} {$method} missing signature/order: " . json_encode( $response );
			}
		}

		// 合法签名仍需查询交易，付款状态与金额校验继续生效。
		foreach ( [ 'paid', 'pending', 'wrong_amount' ] as $trade_result ) {
			$signature = 'valid';
			$response  = run_callback_scenario( compact( 'endpoint', 'method', 'signature', 'trade_result' ) );
			$is_paid   = 'paid' === $trade_result;
			$expected  = [
				'status'           => 'POST' === $method ? 200 : 302,
				'body'             => 'POST' === $method ? ( $is_paid ? 'success' : 'fail' ) : '',
				'location'         => 'POST' === $method ? '' : 'https://shop.example/checkout/order-received/123/?key=wc_order_test_secret',
				'order_lookups'    => 1,
				'trade_queries'    => 1,
				'completed_orders' => $is_paid ? 1 : 0,
			];
			++$case_count;
			if ( $expected !== $response ) {
				$failures[] = "{$endpoint} {$method} {$trade_result}: " . json_encode( $response );
			}
		}

		// 已验签但订单不存在时，保留原有的不含订单凭据的失败行为。
		$response = run_callback_scenario( [
			'endpoint'     => $endpoint,
			'method'       => $method,
			'signature'    => 'valid',
			'out_trade_no' => 'WC-999',
		] );
		$expected = [
			'status'           => 'POST' === $method ? 200 : 302,
			'body'             => 'POST' === $method ? 'fail' : '',
			'location'         => 'POST' === $method ? '' : 'https://shop.example/checkout/',
			'order_lookups'    => 1,
			'trade_queries'    => 0,
			'completed_orders' => 0,
		];
		++$case_count;
		if ( $expected !== $response ) {
			$failures[] = "{$endpoint} {$method} valid signature/unknown order: " . json_encode( $response );
		}

		// 跨应用签名重放（app_id 不匹配或缺失）必须在查单前被拒绝。
		foreach ( [ '2021999999999999', null, '' ] as $bad_app_id ) {
			$response = run_callback_scenario( [
				'endpoint'  => $endpoint,
				'method'    => $method,
				'signature' => 'valid',
				'app_id'    => $bad_app_id,
			] );
			$expected = [
				'status'           => 'POST' === $method ? 200 : 403,
				'body'             => 'fail',
				'location'         => '',
				'order_lookups'    => 0,
				'trade_queries'    => 0,
				'completed_orders' => 0,
			];
			++$case_count;
			if ( $expected !== $response ) {
				$failures[] = "{$endpoint} {$method} bad app_id: " . json_encode( $response );
			}
		}

		// 数组类型参数不能触发 TypeError，必须按验签失败干净拒绝。
		foreach ( [ [ 'signature' => [ 'valid' ] ], [ 'signature' => 'valid', 'out_trade_no' => [ 'WC-123' ] ] ] as $array_case ) {
			$response = run_callback_scenario( array_merge( [ 'endpoint' => $endpoint, 'method' => $method ], $array_case ) );
			$expected = [
				'status'           => 'POST' === $method ? 200 : 403,
				'body'             => 'fail',
				'location'         => '',
				'order_lookups'    => 0,
				'trade_queries'    => 0,
				'completed_orders' => 0,
			];
			++$case_count;
			if ( $expected !== $response ) {
				$failures[] = "{$endpoint} {$method} array param: " . json_encode( $response );
			}
		}

		// 已验签但订单支付方式非支付宝时，不查单且不泄露 order_key。
		$response = run_callback_scenario( [
			'endpoint'       => $endpoint,
			'method'         => $method,
			'signature'      => 'valid',
			'payment_method' => 'cod',
		] );
		$expected = [
			'status'           => 'POST' === $method ? 200 : 302,
			'body'             => 'POST' === $method ? 'fail' : '',
			'location'         => 'POST' === $method ? '' : 'https://shop.example/checkout/',
			'order_lookups'    => 1,
			'trade_queries'    => 0,
			'completed_orders' => 0,
		];
		++$case_count;
		if ( $expected !== $response ) {
			$failures[] = "{$endpoint} {$method} valid signature/cod order: " . json_encode( $response );
		}
	}
}

if ( $failures ) {
	throw new RuntimeException( count( $failures ) . " callback scenarios failed:\n" . implode( "\n", $failures ) );
}

echo "Callback security smoke tests passed ({$case_count} scenarios).\n";
