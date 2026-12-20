<?php
/**
 * The product fixture (SPEC §10): 40 rows in the current site's log table, 30 sent, 7 failed, 3 unknown,
 * spread over the last 10 days. Required by PHPUnit and by `wp eval-file`; returns the rows it inserted.
 *
 * @package Performant\EmailLog
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.NamingConventions.PrefixAllGlobals

global $wpdb;

$subjects = array( 'Welcome', 'Password reset', 'Invoice 1001', 'Newsletter', 'Receipt', 'Order shipped' );
$rows     = array();
for ( $i = 0; $i < 40; $i++ ) {
	$to     = 0 === $i % 5 ? 'ann@lab.test' : ( 1 === $i % 5 ? 'bob@lab.test' : 'user' . $i . '@lab.test' );
	$cc     = 7 === $i ? array( 'cc@lab.test' ) : array();
	$all    = array_merge( array( $to ), $cc );
	$status = 0 === $i % 6 ? 'failed' : ( in_array( $i, array( 3, 13, 23 ), true ) ? 'unknown' : 'sent' );
	$row = array(
		'created'    => gmdate( 'Y-m-d H:i:s', time() - $i * 6 * HOUR_IN_SECONDS ),
		'status'     => $status,
		'origin'     => 'site',
		'recipients' => wp_json_encode(
			array(
				'to'  => array( $to ),
				'cc'  => $cc,
				'bcc' => array(),
			),
			JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
		),
		'addresses'  => ' ' . implode( ' ', $all ) . ' ',
		'subject'    => $subjects[ $i % count( $subjects ) ] . ( 'Invoice 1001' === $subjects[ $i % count( $subjects ) ] ? '' : ' ' . $i ),
		'source'     => 'core',
	);
	$wpdb->insert( $wpdb->prefix . 'perfmail_log', $row );
	$row['id'] = (int) $wpdb->insert_id;
	$rows[]    = $row;
}

return $rows;
