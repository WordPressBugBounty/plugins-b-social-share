<?php
/**
 * Validates the Social Share block's style attributes before they are sent to the
 * front end, where view.js writes them into a <style> element.
 *
 * Each value must be a plausible value for its CSS property (colour, gradient,
 * length ...). Characters that could close a declaration or rule (; { } < > \ " ')
 * never pass, so an attribute cannot add page-wide CSS rules. Invalid values are
 * dropped and the block falls back to its default style.
 *
 * @package b-social-share
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'BSSB_CSS_Sanitizer' ) ) {
	class BSSB_CSS_Sanitizer {

		const BORDER_STYLES = array( 'none', 'hidden', 'dotted', 'dashed', 'solid', 'double', 'groove', 'ridge', 'inset', 'outset' );

		/** Generic check: safe characters only, balanced brackets, no url()/expression(). */
		public static function value( $val, $fallback = '' ) {
			if ( is_int( $val ) || is_float( $val ) ) {
				return is_finite( $val ) ? (string) $val : $fallback;
			}
			if ( ! is_string( $val ) ) {
				return $fallback;
			}

			$str = trim( $val );
			if ( '' === $str ) {
				return $fallback;
			}
			if ( strlen( $str ) > 300 || ! preg_match( '/^[a-zA-Z0-9\s%.,#()\-+\/_]*$/', $str ) ) {
				return $fallback;
			}
			if ( ! self::balanced( $str ) ) {
				return $fallback;
			}
			if ( preg_match( '/(url|expression|image-set|attr|env)\s*\(/i', $str ) ) {
				return $fallback;
			}

			return $str;
		}

		private static function balanced( $str ) {
			$depth = 0;
			$len   = strlen( $str );
			for ( $i = 0; $i < $len; $i++ ) {
				if ( '(' === $str[ $i ] ) {
					$depth++;
				} elseif ( ')' === $str[ $i ] ) {
					$depth--;
					if ( $depth < 0 ) {
						return false;
					}
				}
			}
			return 0 === $depth;
		}

		private static function is_var( $str ) {
			return (bool) preg_match( '/^var\(--[a-z0-9_-]+\)$/i', $str );
		}

		public static function color( $val, $fallback = '' ) {
			$str = self::value( $val );
			if ( '' === $str ) {
				return $fallback;
			}

			$valid = preg_match( '/^#([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $str )
				|| preg_match( '/^(rgba?|hsla?|hwb|lab|lch|oklab|oklch|color)\([a-z0-9\s%.,\/+-]*\)$/i', $str )
				|| preg_match( '/^[a-z]{3,20}$/i', $str )
				|| self::is_var( $str );

			return $valid ? $str : $fallback;
		}

		public static function gradient( $val, $fallback = null ) {
			$str = self::value( $val );
			if ( '' === $str ) {
				return $fallback;
			}

			return ( preg_match( '/^(repeating-)?(linear|radial|conic)-gradient\(.+\)$/i', $str ) || self::is_var( $str ) ) ? $str : $fallback;
		}

		public static function length( $val, $fallback = '' ) {
			$str = self::value( $val );
			if ( '' === $str ) {
				return $fallback;
			}

			$valid = preg_match( '/^-?(\d+|\d*\.\d+)(px|em|rem|%|vw|vh|vmin|vmax|pt|ch|ex)?$/i', $str )
				|| preg_match( '/^(auto|0)$/i', $str )
				|| preg_match( '/^calc\(.+\)$/i', $str )
				|| self::is_var( $str );

			return $valid ? $str : $fallback;
		}

		private static function arr( $val ) {
			return is_array( $val ) ? $val : array();
		}

		/** Keys holding null are removed so the front end uses its default instead. */
		private static function clean( $arr ) {
			return array_filter( $arr, function ( $v ) {
				return null !== $v;
			} );
		}

		public static function icon( $icon ) {
			$i   = self::arr( $icon );
			$out = $i;

			$out['color'] = self::color( $i['color'] ?? '', 'inherit' );
			if ( array_key_exists( 'colorType', $i ) ) {
				$out['colorType'] = 'gradient' === $i['colorType'] ? 'gradient' : 'solid';
			}
			if ( array_key_exists( 'gradient', $i ) ) {
				$out['gradient'] = self::gradient( $i['gradient'] );
			}
			if ( array_key_exists( 'fontSize', $i ) ) {
				$out['fontSize'] = self::length( $i['fontSize'], null );
			}
			if ( isset( $out['colorType'] ) && 'gradient' === $out['colorType'] && empty( $out['gradient'] ) ) {
				$out['colorType'] = 'solid';
			}
			if ( isset( $i['class'] ) ) {
				$out['class'] = is_string( $i['class'] ) ? sanitize_text_field( $i['class'] ) : '';
			}

			return self::clean( $out );
		}

		public static function background( $bg ) {
			$b   = self::arr( $bg );
			$out = $b;

			if ( array_key_exists( 'type', $b ) ) {
				$out['type'] = in_array( $b['type'], array( 'solid', 'gradient', 'image' ), true ) ? $b['type'] : 'solid';
			}
			if ( array_key_exists( 'color', $b ) ) {
				$out['color'] = self::color( $b['color'] );
			}
			if ( array_key_exists( 'gradient', $b ) ) {
				$out['gradient'] = self::gradient( $b['gradient'] );
			}
			if ( array_key_exists( 'overlayColor', $b ) ) {
				$out['overlayColor'] = self::color( $b['overlayColor'] );
			}
			foreach ( array( 'position', 'size', 'repeat', 'attachment' ) as $key ) {
				if ( array_key_exists( $key, $b ) ) {
					$v           = is_string( $b[ $key ] ) ? $b[ $key ] : '';
					$out[ $key ] = preg_match( '/^[a-z0-9\s%.-]*$/i', $v ) ? self::value( $v ) : '';
				}
			}
			if ( array_key_exists( 'image', $b ) ) {
				$img          = self::arr( $b['image'] );
				$img['url']   = isset( $img['url'] ) && is_string( $img['url'] ) ? esc_url_raw( $img['url'], array( 'http', 'https' ) ) : '';
				$out['image'] = $img;
			}

			return self::clean( $out );
		}

		public static function border( $border ) {
			$b   = self::arr( $border );
			$out = $b;

			if ( array_key_exists( 'width', $b ) ) {
				$out['width'] = self::length( $b['width'] );
			}
			if ( array_key_exists( 'style', $b ) ) {
				$style        = is_string( $b['style'] ) ? strtolower( $b['style'] ) : '';
				$out['style'] = in_array( $style, self::BORDER_STYLES, true ) ? $style : 'solid';
			}
			if ( array_key_exists( 'color', $b ) ) {
				$out['color'] = self::color( $b['color'] );
			}
			if ( array_key_exists( 'side', $b ) ) {
				$out['side'] = is_string( $b['side'] ) && preg_match( '/^[a-z\s,-]*$/i', $b['side'] ) ? $b['side'] : 'all';
			}
			if ( array_key_exists( 'radius', $b ) ) {
				$out['radius'] = self::value( $b['radius'] );
			}

			return self::clean( $out );
		}

		public static function shadow( $shadow ) {
			$s   = self::arr( $shadow );
			$out = $s;

			foreach ( array( 'hOffset', 'vOffset', 'blur', 'spreed' ) as $key ) {
				if ( array_key_exists( $key, $s ) ) {
					$out[ $key ] = self::length( $s[ $key ], '0px' );
				}
			}
			if ( array_key_exists( 'color', $s ) ) {
				$out['color'] = self::color( $s['color'], '#7090b0' );
			}
			if ( array_key_exists( 'isInset', $s ) ) {
				$out['isInset'] = true === $s['isInset'];
			}

			return self::clean( $out );
		}

		/** Sanitizes the attributes render.php passes to the front end. */
		public static function attributes( $attrs ) {
			$attrs = self::arr( $attrs );

			if ( isset( $attrs['socials'] ) ) {
				$socials = array();
				foreach ( self::arr( $attrs['socials'] ) as $social ) {
					$social = self::arr( $social );
					if ( isset( $social['icon'] ) ) {
						$social['icon'] = self::icon( $social['icon'] );
					}
					$socials[] = $social;
				}
				$attrs['socials'] = $socials;
			}

			foreach ( array( 'background', 'hoverBackground' ) as $key ) {
				if ( isset( $attrs[ $key ] ) ) {
					$attrs[ $key ] = self::background( $attrs[ $key ] );
				}
			}
			foreach ( array( 'border', 'hoverBorder' ) as $key ) {
				if ( isset( $attrs[ $key ] ) ) {
					$attrs[ $key ] = self::border( $attrs[ $key ] );
				}
			}
			if ( isset( $attrs['shadow'] ) ) {
				$attrs['shadow'] = self::shadow( $attrs['shadow'] );
			}
			if ( isset( $attrs['hoverIconColor'] ) ) {
				$attrs['hoverIconColor'] = self::color( $attrs['hoverIconColor'] );
			}
			foreach ( array( 'alignment', 'size', 'gap', 'padding', 'margin', 'direction', 'transform', 'positionType' ) as $key ) {
				if ( isset( $attrs[ $key ] ) ) {
					$attrs[ $key ] = self::value( $attrs[ $key ] );
				}
			}

			return $attrs;
		}
	}
}
