# Wenprise Alipay Gateway For WooCommerce #
Contributors: iwillhappy1314
Donate link: https://www.wpzhiku.com/
Tags: Alipay, WooCommerce, Woocommerce Payment Gateway, 支付宝支付, Alipay Payment Gateway
Requires PHP: 7.4
Requires at least: 4.7
Tested up to: 7.0
WC requires at least: 3.6
WC tested up to: 9.1
Stable tag: 3.1.4
License: GPL-2.0+


Alipay payment gateway for WooCommerce, WooCommerce 支付宝免费全功能支付网关。

## Description ##
**功能更全面的 WooCommerce 免费支付宝支付网关**，企业版，需要支付宝企业认证才可以使用。支持功能如下：

* 支持所有 WooCommerce 产品类型
* PC端扫码或登录账户支付
* 移动端调起支付宝APP、登录wap版支付宝支付
* 支持支付宝同步回调和异步回调
* 支持主动查询支付宝订单完成状态的功能
* 支持在 WooCommerce 订单中直接通过支付宝支付退款，退款原路返回
* 货币不是人民币时，可以设置一个固定汇率
* 支持设置订单前缀
* 兼容高性能存储功能
* 支持结账区块页面

### 插件设置方法及使用教程 ###
[Wenprise Alipay Gateway For WooCommerce 插件设置教程](https://www.wpzhiku.com/wenprise-alipay-gateway-for-woocommerce-document/)

### 付费设置服务 ###
如果你不想自己动手设置，或者自己设置有困难，可以购买我们的付费设置服务。
[WooCommerce支付宝插件设置服务](https://www.wpzhiku.com/product/woocommerce-alipay-service/)

### WordPress插件定制开发服务 ###
``
我们还提供 WordPress 定制开发服务，有需要的朋友可通过下面的页面联系我们。
``
[WordPress插件定制开发服务](https://www.wpzhiku.com/service/plugin/)

### 微信支付网关 ###
[Wenprise WeChatPay Payment Gateway For WooCommerce](https://wordpress.org/plugins/wenprise-wechatpay-checkout-for-woocommerce/)

### Support 技术支持 ###

Email: amos@wpcio.com

## Installation ##

1. 上传插件到`/wp-content/plugins/` 目录，或在 WordPress 安装插件界面搜索 "Wenprise Alipay Gateway For WooCommerce"，点击安装。
2. 在插件管理菜单激活插件

## Upgrade Notice ##

更新之前，请先备份数据库。


## Frequently Asked Questions ##

### 支持支付宝海外版吗？ ###
这个插件只支持支付宝国内版，海外版需要另外的插件支持，后续会发布另外一个插件。

### 支持在微信中使用吗？###
因为微信无耻的屏蔽掉了支付宝支付，所以本插件不支持在微信中使用，在微信中支付时，插件会自动屏蔽掉自己，以免不能支付带来不好的用户体验。

### 如何自定义支付宝网关地址（例如沙箱或代理地址）？ ###
可以通过 `wenprise_alipay_gateway_url` Filter 修改插件使用的支付宝网关地址，该钩子会传入当前网关地址 `$gateway_url` 以及是否为沙箱模式 `$is_sandbox_mod`：

``
add_filter( 'wenprise_alipay_gateway_url', function ( $gateway_url, $is_sandbox_mod ) {
	if ( $is_sandbox_mod ) {
		return 'https://openapi-sandbox.dl.alipaydev.com/gateway.do';
	}

	return $gateway_url;
}, 10, 2 );
``

## Screenshots ##
* Setting
* payment

## Changelog ##

### 3.1.4 ###
* 更新支付宝沙箱网关地址为新版 `https://openapi-sandbox.dl.alipaydev.com/gateway.do`
* 更新后台设置中的支付宝沙箱控制台链接
* 新增 `wenprise_alipay_gateway_url` Filter，支持自定义支付宝正式或沙箱网关地址

### 3.1.3 ###
* 增强支付宝同步/异步回调安全校验，验签与 app_id 校验前置，阻止未授权请求泄露订单凭据
* 增强回调及前端订单查询接口参数类型与异常处理安全性
* 新增回调安全回归测试

### 3.1.2 ###
* 将支付宝官方 V2 SDK 更新至 alipay-sdk-PHP-4.20.1435.ALL
* 修复 PHP 8 中 OpenSSL 密钥释放产生的弃用警告
* 当面付二维码改为后端生成 SVG，避免依赖 WooCommerce 内部二维码脚本
* 统一首次创建和刷新二维码的支付宝预下单与错误处理流程
* 修复旧版全局语言包导致二维码页面先显示英文再切换中文的问题

### 3.1.1 ###
* 规范 text domain

### 3.1.0 ###
* 精简支付宝 SDK，只保留必要的类

### 3.0.0 ###
* 更换为支付宝官方 SDK
* 当面付增加二维码过期处理
* 安全增强
* UI 优化

### 2.0.0 ###
* 支持结账区块

### 1.3.2 ###
* 解决某些情况下，金额小数位数过长的Bug
* 兼容TranslatePress插件
* 优化支付引导样式

### 1.3.1 ###
* 兼容高性能存储
* 修改查看订单页面为结帐链接

### 1.3.0 ###
* 取消结帐支付页面自动跳转，因为这种方式被越来越多的浏览器屏蔽，导致结帐错误

### 1.2.5 ###
* 支持当面付
* bugfix

### 1.2.0 ###
* 支持当面付
* bugfix

### 1.1.3 ###
* 修复重新支付页面中，选择其他支付方法也会打开微信支付页面的 Bug

### 1.1.2 ###
* 增加支付跳转中间页面

### 1.1.1 ###
* 实现重新支付按钮在新表页中打开

### 1.1.0 ###
* 通过 checkout.js triggerHandler 方法解决支付宝弹窗被屏蔽的问题。
* 添加订单号前缀功能

### 1.0.9 ###
* 修复电脑网站支付弹窗被屏蔽的问题
* 修复生成订单后，购物车没有被正确清空的问题

### 1.0.8 ###
* 修复 Block UI 弹窗在移动端显示不全的问题

### 1.0.7 ###
* 防止 WooCommerce 禁用时报错

### 1.0.6 ###
* 同步验证出错时，提示信息而不是显示空白页面

### 1.0.5 ###
* 修复某些情况下，图标不显示的问题

### 1.0.4 ###
* 修复某些情况下未支付时，显示支付成功的 Bug

### 1.0.3 ###
* 修改支付宝跳转方式为站内页面代理，以便在在新窗口中打开、同时弹出支付确认窗口
* 增加主动查询功能、以便在其他验证方式不可用时，验证订单是否支付

### 1.0.2 ###
* Bugfix

### 1.0 ###
* 初次发布
