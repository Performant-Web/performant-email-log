<?php
/**
 * The large product fixture (SPEC §10): 10,000 rows in the current site's log table, half of them with a
 * 20 KB stored HTML body, the result mix of the small fixture (by `id` modulo), `created` spread over the
 * last 30 days. Deterministic. Required by PHPUnit and by `wp eval-file`; returns the number of rows inserted.
 *
 * @package Performant\EmailLog
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL,WordPress.NamingConventions.PrefixAllGlobals

global $wpdb;

$table    = $wpdb->prefix . 'perfmail_log';
$total    = 10000;
$batch    = 50; // 50 rows with a 20 KB body each stays well under max_allowed_packet.
$now      = time();
$subjects = array( 'Welcome', 'Password reset', 'Invoice 1001', 'Newsletter', 'Receipt', 'Order shipped' );
$body     = '<html><body>' . str_repeat( '<p>Lorem ipsum dolor sit amet, consectetur adipiscing elit.</p>', 300 );
$body     = substr( $body, 0, 20 * 1024 - 14 ) . '</body></html>';
$columns  = '(created, status, origin, recipients, addresses, subject, source, body_state, body)';

for ( $start = 0; $start < $total; $start += $batch ) {
	$values = array();
	for ( $i = $start; $i < $start + $batch; $i++ ) {
		$to      = 0 === $i % 5 ? 'ann@lab.test' : ( 1 === $i % 5 ? 'bob@lab.test' : 'user' . $i . '@lab.test' );
		$status  = 0 === $i % 6 ? 'failed' : ( 3 === $i % 10 ? 'unknown' : 'sent' );
		$stored   = 0 === $i % 2;
		$values[] = $wpdb->prepare(
			'(%s, %s, %s, %s, %s, %s, %s, %s, %s)',
			gmdate( 'Y-m-d H:i:s', $now - (int) ( $i * 30 * DAY_IN_SECONDS / $total ) ),
			$status,
			'site',
			wp_json_encode(
				array(
					'to'  => array( $to ),
					'cc'  => array(),
					'bcc' => array(),
				)
			),
			' ' . $to . ' ',
			$subjects[ $i % count( $subjects ) ] . ' ' . $i,
			'core',
			$stored ? 'stored' : 'off',
			$stored ? $body : null
		);
	}
	$wpdb->query( "INSERT INTO {$table} {$columns} VALUES " . implode( ',', $values ) );
}

return $total;
