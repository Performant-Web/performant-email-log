<?php
/**
 * Conflict suite (SPEC §11), run with `wp eval-file`: a WooCommerce order email with a PDF attached.
 * Dev only: tests/ never ships (.distignore).
 *
 * @package Performant\EmailLog
 */

ini_set( 'memory_limit', '512M' ); // phpcs:ignore WordPress.PHP.IniSet.memory_limit_Disallowed -- WooCommerce needs more than the CLI's 128M.

$perfmail_pdf = trailingslashit( get_temp_dir() ) . 'perfmail-invoice-1001.pdf';
file_put_contents( $perfmail_pdf, "%PDF-1.4\n%%EOF\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test file.

add_filter(
	'woocommerce_email_attachments',
	static function ( $attachments ) use ( $perfmail_pdf ) {
		$attachments[] = $perfmail_pdf;
		return $attachments;
	}
);

$perfmail_order = wc_create_order();
$perfmail_order->set_billing_email( 'ok@lab.test' );
$perfmail_order->set_billing_first_name( 'Lab' );
$perfmail_order->save();

WC()->mailer()->get_emails()['WC_Email_Customer_Processing_Order']->trigger( $perfmail_order->get_id(), $perfmail_order );
echo (int) $perfmail_order->get_id(), "\n";
