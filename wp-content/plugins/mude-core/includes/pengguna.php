<?php
/**
 * Keeps the user accounts from visitors: a user name is half of a login.
 */

defined( 'ABSPATH' ) || exit;

add_filter( 'rest_pre_dispatch', 'mude_core_tutup_pengguna', 10, 3 );
add_filter( 'oembed_response_data', 'mude_core_tanpa_penulis' );

/**
 * Refuses the user routes of the REST API to visitors. The block editor is logged in.
 *
 * @param mixed           $hasil      Result so far, null to go on.
 * @param WP_REST_Server  $server     REST server.
 * @param WP_REST_Request $permintaan Request.
 * @return mixed
 */
function mude_core_tutup_pengguna( $hasil, $server, $permintaan ) {
	// Core matches its routes without regard to case.
	if ( is_user_logged_in() || ! preg_match( '#^/wp/v2/users(/|$)#i', $permintaan->get_route() ) ) {
		return $hasil;
	}
	// A response, not a WP_Error: the batch endpoint of core crashes on an error object here.
	return rest_convert_error_to_response( new WP_Error( 'mude_core_pengguna', 'Masuk untuk melihat data pengguna.', array( 'status' => 401 ) ) );
}

/**
 * Takes the author out of the oEmbed data of a page or article.
 *
 * @param array<string,mixed> $data oEmbed data.
 * @return array<string,mixed>
 */
function mude_core_tanpa_penulis( array $data ): array {
	unset( $data['author_name'], $data['author_url'] );
	return $data;
}
