<?php
namespace LWFL;
defined( 'ABSPATH' ) || exit;

final class Providers {
	public const FACEBOOK_VERSION = 'v26.0';
	private static array $extensions = array();

	/** Register a provider from an installed companion plugin during bootstrap. */
	public static function register_extension( string $slug, array $definition, callable $authorization, callable $exchange ): void {
		if ( ! preg_match( '/^[a-z][a-z0-9_]{0,15}$/D', $slug ) || isset( Settings::definitions()[ $slug ] ) ) {
			return;
		}
		self::$extensions[ $slug ] = array( 'definition' => $definition, 'authorization' => $authorization, 'exchange' => $exchange );
	}

	public static function extension_definitions(): array {
		return array_map( static function ( array $entry ): array { return $entry['definition']; }, self::$extensions );
	}

	public static function callback( string $provider ): string { return Support::route( 'callback', array( 'provider' => $provider ) ); }
	public static function authorization( string $provider, array $config, array $state, string $key ): string {
		if ( ! isset( Settings::available()[ $provider ] ) ) { return ''; }
		if ( isset( self::$extensions[ $provider ] ) ) { return ( self::$extensions[ $provider ]['authorization'] )( $config, $state, $key ); }
		$args = array( 'client_id' => $config['id'], 'redirect_uri' => self::callback( $provider ), 'response_type' => 'code', 'state' => $key );
		if ( 'facebook' === $provider ) {
			$args['scope'] = 'public_profile,email';
			return Support::query( $args, 'https://www.facebook.com/' . self::FACEBOOK_VERSION . '/dialog/oauth' );
		}
		$args['nonce'] = $state['nonce'];
		$args['code_challenge'] = self::base64url( hash( 'sha256', $state['verifier'], true ) );
		$args['code_challenge_method'] = 'S256';
		$args['scope'] = 'openid email profile';
		return Support::query( $args, 'https://accounts.google.com/o/oauth2/v2/auth' );
	}
	public static function exchange( string $provider, array $config, array $state, string $code ) {
		if ( ! isset( Settings::available()[ $provider ] ) || '' === $code || strlen( $code ) > 4096 ) { return Support::error( __( 'The authorization code is invalid. Sign in again.', 'lw-fast-login' ) ); }
		if ( isset( self::$extensions[ $provider ] ) ) { return ( self::$extensions[ $provider ]['exchange'] )( $config, $state, $code ); }
		$body = array( 'client_id' => $config['id'], 'client_secret' => $config['secret'], 'code' => $code, 'redirect_uri' => self::callback( $provider ) );
		if ( 'facebook' === $provider ) {
			$token = Support::http( Support::query( $body, 'https://graph.facebook.com/' . self::FACEBOOK_VERSION . '/oauth/access_token' ) );
		} else {
			$body['grant_type'] = 'authorization_code';
			$body['code_verifier'] = $state['verifier'];
			$token = Support::http( 'https://oauth2.googleapis.com/token', array( 'method' => 'POST', 'body' => $body ) );
		}
		if ( is_wp_error( $token ) ) { return $token; }
		if ( ! isset( $token['access_token'] ) || ! is_string( $token['access_token'] ) || '' === $token['access_token'] ) { return Support::error( __( 'The provider did not return valid authorization data.', 'lw-fast-login' ) ); }
		if ( 'facebook' === $provider ) { return self::facebook( $config, $token['access_token'] ); }
		if ( empty( $token['id_token'] ) || ! is_string( $token['id_token'] ) ) { return Support::error( __( 'The provider did not return a verifiable identity.', 'lw-fast-login' ) ); }
		$claims = self::google( $token['id_token'], $config['id'], $state['nonce'] );
		if ( ! is_wp_error( $claims ) && isset( $claims['at_hash'] ) && ( ! is_string( $claims['at_hash'] ) || ! hash_equals( self::base64url( substr( hash( 'sha256', $token['access_token'], true ), 0, 16 ) ), $claims['at_hash'] ) ) ) { return Support::error( __( 'The authorization data did not match.', 'lw-fast-login' ) ); }
		if ( is_wp_error( $claims ) ) { return $claims; }
		return array( 'provider' => $provider, 'app' => $config['id'], 'sub' => $claims['sub'], 'name' => sanitize_text_field( is_string( $claims['name'] ?? null ) ? $claims['name'] : '' ), 'email' => is_string( $claims['email'] ?? null ) ? sanitize_email( $claims['email'] ) : '', 'verified' => true === ( $claims['email_verified'] ?? false ) );
	}
	public static function claims( array $claims, string $client, string $nonce, array $issuers ) {
		$aud = $claims['aud'] ?? null;
		$audience = is_string( $aud ) ? $aud === $client : ( is_array( $aud ) && in_array( $client, $aud, true ) && ( $claims['azp'] ?? '' ) === $client );
		if ( ! $audience || ! in_array( $claims['iss'] ?? null, $issuers, true ) || ! is_string( $claims['sub'] ?? null ) || '' === $claims['sub'] || strlen( $claims['sub'] ) > 255 || ! is_int( $claims['exp'] ?? null ) || $claims['exp'] <= time() || ! is_int( $claims['iat'] ?? null ) || $claims['iat'] > time() + 60 || ! is_string( $claims['nonce'] ?? null ) || ! hash_equals( $nonce, $claims['nonce'] ) || ( isset( $claims['azp'] ) && $claims['azp'] !== $client ) || ( isset( $claims['nbf'] ) && ( ! is_int( $claims['nbf'] ) || $claims['nbf'] > time() + 60 ) ) ) {
			return Support::error( __( 'Identity verification failed or expired. Sign in again.', 'lw-fast-login' ) );
		}
		return $claims;
	}
	public static function base64url( string $value ): string { return rtrim( strtr( base64_encode( $value ), '+/', '-_' ), '=' ); }
	private static function decode( string $value ) {
		if ( ! preg_match( '/^[A-Za-z0-9_-]+$/D', $value ) ) { return false; }
		return base64_decode( strtr( $value, '-_', '+/' ), true );
	}
	/** Only RS256 with Google's fixed JWKS origin is accepted; no JWT-supplied URLs. */
	public static function google( string $jwt, string $client, string $nonce ) {
		$parts = explode( '.', $jwt );
		if ( 3 !== count( $parts ) || strlen( $jwt ) > 32768 || ! function_exists( 'openssl_verify' ) ) { return Support::error( __( 'Could not verify the Google identity.', 'lw-fast-login' ) ); }
		$header = json_decode( (string) self::decode( $parts[0] ), true );
		$claims = json_decode( (string) self::decode( $parts[1] ), true );
		$sig = self::decode( $parts[2] );
		if ( ! is_array( $header ) || 'RS256' !== ( $header['alg'] ?? '' ) || ! is_string( $header['kid'] ?? null ) || strlen( $header['kid'] ) > 255 || ! empty( $header['crit'] ) || ! is_array( $claims ) || ! is_string( $sig ) ) { return Support::error( __( 'The format of the Google identity signature is invalid.', 'lw-fast-login' ) ); }
		$keys = get_transient( 'lwfl_google_keys' );
		$match = null;
		for ( $attempt = 0; $attempt < 2; ++$attempt ) {
			if ( ! is_array( $keys ) || $attempt ) {
				$keys = Support::http( 'https://www.googleapis.com/oauth2/v3/certs' );
				if ( is_wp_error( $keys ) ) { return $keys; }
				set_transient( 'lwfl_google_keys', $keys, 3600 );
			}
			foreach ( $keys['keys'] ?? array() as $key ) {
				if ( is_array( $key ) && ( $key['kid'] ?? '' ) === $header['kid'] && ( $key['kty'] ?? '' ) === 'RSA' && ( $key['alg'] ?? '' ) === 'RS256' && ( $key['use'] ?? '' ) === 'sig' ) { $match = $key; break; }
			}
			if ( $match ) { break; }
		}
		$pem = $match ? self::rsa_key( $match ) : '';
		if ( '' === $pem || 1 !== openssl_verify( $parts[0] . '.' . $parts[1], $sig, $pem, OPENSSL_ALGO_SHA256 ) ) { return Support::error( __( 'The Google identity signature is invalid.', 'lw-fast-login' ) ); }
		return self::claims( $claims, $client, $nonce, array( 'https://accounts.google.com', 'accounts.google.com' ) );
	}
	private static function der( int $tag, string $value ): string {
		$length = strlen( $value );
		if ( $length < 128 ) { return chr( $tag ) . chr( $length ) . $value; }
		$encoded = ltrim( pack( 'N', $length ), "\0" );
		return chr( $tag ) . chr( 128 + strlen( $encoded ) ) . $encoded . $value;
	}
	private static function rsa_key( array $jwk ): string {
		$n = is_string( $jwk['n'] ?? null ) ? self::decode( $jwk['n'] ) : false;
		$e = is_string( $jwk['e'] ?? null ) ? self::decode( $jwk['e'] ) : false;
		if ( ! is_string( $n ) || strlen( $n ) < 256 || strlen( $n ) > 1024 || ! is_string( $e ) || strlen( $e ) > 8 || '' === $e ) { return ''; }
		$n = ord( $n[0] ) > 127 ? "\0" . $n : $n;
		$e = ord( $e[0] ) > 127 ? "\0" . $e : $e;
		$rsa = self::der( 48, self::der( 2, $n ) . self::der( 2, $e ) );
		$algorithm = hex2bin( '300d06092a864886f70d0101010500' );
		return "-----BEGIN PUBLIC KEY-----\n" . chunk_split( base64_encode( self::der( 48, $algorithm . self::der( 3, "\0" . $rsa ) ) ), 64, "\n" ) . "-----END PUBLIC KEY-----\n";
	}
	private static function facebook( array $config, string $token ) {
		$base = 'https://graph.facebook.com/' . self::FACEBOOK_VERSION;
		$debug = Support::http( Support::query( array( 'input_token' => $token, 'access_token' => $config['id'] . '|' . $config['secret'] ), $base . '/debug_token' ) );
		if ( is_wp_error( $debug ) ) { return $debug; }
		$data = $debug['data'] ?? array();
		if ( ! is_array( $data ) || true !== ( $data['is_valid'] ?? false ) || (string) ( $data['app_id'] ?? '' ) !== $config['id'] || 'USER' !== ( $data['type'] ?? '' ) || ! is_string( $data['user_id'] ?? null ) || ! preg_match( '/^[0-9]+$/D', $data['user_id'] ) || ! isset( $data['expires_at'] ) || ( 0 !== $data['expires_at'] && (int) $data['expires_at'] <= time() ) || ( ! empty( $data['data_access_expires_at'] ) && (int) $data['data_access_expires_at'] <= time() ) ) { return Support::error( __( 'The Facebook authorization has expired or belongs to a different app.', 'lw-fast-login' ) ); }
		$profile = Support::http( Support::query( array( 'fields' => 'id,name,email', 'appsecret_proof' => hash_hmac( 'sha256', $token, $config['secret'] ) ), $base . '/me' ), array( 'headers' => array( 'Authorization' => 'Bearer ' . $token ) ) );
		if ( is_wp_error( $profile ) ) { return $profile; }
		if ( ( $profile['id'] ?? '' ) !== $data['user_id'] ) { return Support::error( __( 'The Facebook account information did not match.', 'lw-fast-login' ) ); }
		return array( 'provider' => 'facebook', 'app' => $config['id'], 'sub' => $profile['id'], 'name' => sanitize_text_field( is_string( $profile['name'] ?? null ) ? $profile['name'] : '' ), 'email' => is_string( $profile['email'] ?? null ) ? sanitize_email( $profile['email'] ) : '', 'verified' => false );
	}
}
