<?php
/**
 * Countries: ISO 3166-1 alpha-2 code => English name and international dial code.
 * The list matches the bundled intl-tel-input library (its flags and phone picker);
 * names are shown in the site language when PHP's intl extension is available.
 *
 * @package FormStudio
 */

defined( 'ABSPATH' ) || exit;

class FStudio_Countries {

	/** @var array<string,array{0:string,1:string,2:string}> code => [English name, dial code, domestic prefix] */
	const DATA = array(
		'af' => array( 'Afghanistan', '93', '0' ),
		'ax' => array( 'Åland Islands', '358', '0' ),
		'al' => array( 'Albania', '355', '0' ),
		'dz' => array( 'Algeria', '213', '0' ),
		'as' => array( 'American Samoa', '1', '1' ),
		'ad' => array( 'Andorra', '376', '' ),
		'ao' => array( 'Angola', '244', '' ),
		'ai' => array( 'Anguilla', '1', '1' ),
		'ag' => array( 'Antigua & Barbuda', '1', '1' ),
		'ar' => array( 'Argentina', '54', '0' ),
		'am' => array( 'Armenia', '374', '0' ),
		'aw' => array( 'Aruba', '297', '' ),
		'ac' => array( 'Ascension Island', '247', '' ),
		'au' => array( 'Australia', '61', '0' ),
		'at' => array( 'Austria', '43', '0' ),
		'az' => array( 'Azerbaijan', '994', '0' ),
		'bs' => array( 'Bahamas', '1', '1' ),
		'bh' => array( 'Bahrain', '973', '' ),
		'bd' => array( 'Bangladesh', '880', '0' ),
		'bb' => array( 'Barbados', '1', '1' ),
		'by' => array( 'Belarus', '375', '8' ),
		'be' => array( 'Belgium', '32', '0' ),
		'bz' => array( 'Belize', '501', '' ),
		'bj' => array( 'Benin', '229', '' ),
		'bm' => array( 'Bermuda', '1', '1' ),
		'bt' => array( 'Bhutan', '975', '' ),
		'bo' => array( 'Bolivia', '591', '0' ),
		'ba' => array( 'Bosnia & Herzegovina', '387', '0' ),
		'bw' => array( 'Botswana', '267', '' ),
		'br' => array( 'Brazil', '55', '0' ),
		'io' => array( 'British Indian Ocean Territory', '246', '' ),
		'vg' => array( 'British Virgin Islands', '1', '1' ),
		'bn' => array( 'Brunei', '673', '' ),
		'bg' => array( 'Bulgaria', '359', '0' ),
		'bf' => array( 'Burkina Faso', '226', '' ),
		'bi' => array( 'Burundi', '257', '' ),
		'ci' => array( 'Côte d’Ivoire', '225', '' ),
		'kh' => array( 'Cambodia', '855', '0' ),
		'cm' => array( 'Cameroon', '237', '' ),
		'ca' => array( 'Canada', '1', '1' ),
		'cv' => array( 'Cape Verde', '238', '' ),
		'bq' => array( 'Caribbean Netherlands', '599', '' ),
		'ky' => array( 'Cayman Islands', '1', '1' ),
		'cf' => array( 'Central African Republic', '236', '' ),
		'td' => array( 'Chad', '235', '' ),
		'cl' => array( 'Chile', '56', '' ),
		'cn' => array( 'China', '86', '0' ),
		'cx' => array( 'Christmas Island', '61', '0' ),
		'cc' => array( 'Cocos (Keeling) Islands', '61', '0' ),
		'co' => array( 'Colombia', '57', '0' ),
		'km' => array( 'Comoros', '269', '' ),
		'cg' => array( 'Congo - Brazzaville', '242', '' ),
		'cd' => array( 'Congo - Kinshasa', '243', '0' ),
		'ck' => array( 'Cook Islands', '682', '' ),
		'cr' => array( 'Costa Rica', '506', '' ),
		'hr' => array( 'Croatia', '385', '0' ),
		'cu' => array( 'Cuba', '53', '0' ),
		'cw' => array( 'Curaçao', '599', '' ),
		'cy' => array( 'Cyprus', '357', '' ),
		'cz' => array( 'Czechia', '420', '' ),
		'dk' => array( 'Denmark', '45', '' ),
		'dj' => array( 'Djibouti', '253', '' ),
		'dm' => array( 'Dominica', '1', '1' ),
		'do' => array( 'Dominican Republic', '1', '1' ),
		'ec' => array( 'Ecuador', '593', '0' ),
		'eg' => array( 'Egypt', '20', '0' ),
		'sv' => array( 'El Salvador', '503', '' ),
		'gq' => array( 'Equatorial Guinea', '240', '' ),
		'er' => array( 'Eritrea', '291', '0' ),
		'ee' => array( 'Estonia', '372', '' ),
		'sz' => array( 'Eswatini', '268', '' ),
		'et' => array( 'Ethiopia', '251', '0' ),
		'fk' => array( 'Falkland Islands', '500', '' ),
		'fo' => array( 'Faroe Islands', '298', '' ),
		'fj' => array( 'Fiji', '679', '' ),
		'fi' => array( 'Finland', '358', '0' ),
		'fr' => array( 'France', '33', '0' ),
		'gf' => array( 'French Guiana', '594', '0' ),
		'pf' => array( 'French Polynesia', '689', '' ),
		'ga' => array( 'Gabon', '241', '' ),
		'gm' => array( 'Gambia', '220', '' ),
		'ge' => array( 'Georgia', '995', '0' ),
		'de' => array( 'Germany', '49', '0' ),
		'gh' => array( 'Ghana', '233', '0' ),
		'gi' => array( 'Gibraltar', '350', '' ),
		'gr' => array( 'Greece', '30', '' ),
		'gl' => array( 'Greenland', '299', '' ),
		'gd' => array( 'Grenada', '1', '1' ),
		'gp' => array( 'Guadeloupe', '590', '0' ),
		'gu' => array( 'Guam', '1', '1' ),
		'gt' => array( 'Guatemala', '502', '' ),
		'gg' => array( 'Guernsey', '44', '0' ),
		'gn' => array( 'Guinea', '224', '' ),
		'gw' => array( 'Guinea-Bissau', '245', '' ),
		'gy' => array( 'Guyana', '592', '' ),
		'ht' => array( 'Haiti', '509', '' ),
		'hn' => array( 'Honduras', '504', '' ),
		'hk' => array( 'Hong Kong SAR China', '852', '' ),
		'hu' => array( 'Hungary', '36', '06' ),
		'is' => array( 'Iceland', '354', '' ),
		'in' => array( 'India', '91', '0' ),
		'id' => array( 'Indonesia', '62', '0' ),
		'ir' => array( 'Iran', '98', '0' ),
		'iq' => array( 'Iraq', '964', '0' ),
		'ie' => array( 'Ireland', '353', '0' ),
		'im' => array( 'Isle of Man', '44', '0' ),
		'il' => array( 'Israel', '972', '0' ),
		'it' => array( 'Italy', '39', '' ),
		'jm' => array( 'Jamaica', '1', '1' ),
		'jp' => array( 'Japan', '81', '0' ),
		'je' => array( 'Jersey', '44', '0' ),
		'jo' => array( 'Jordan', '962', '0' ),
		'kz' => array( 'Kazakhstan', '7', '8' ),
		'ke' => array( 'Kenya', '254', '0' ),
		'ki' => array( 'Kiribati', '686', '0' ),
		'xk' => array( 'Kosovo', '383', '0' ),
		'kw' => array( 'Kuwait', '965', '' ),
		'kg' => array( 'Kyrgyzstan', '996', '0' ),
		'la' => array( 'Laos', '856', '0' ),
		'lv' => array( 'Latvia', '371', '' ),
		'lb' => array( 'Lebanon', '961', '0' ),
		'ls' => array( 'Lesotho', '266', '' ),
		'lr' => array( 'Liberia', '231', '0' ),
		'ly' => array( 'Libya', '218', '0' ),
		'li' => array( 'Liechtenstein', '423', '0' ),
		'lt' => array( 'Lithuania', '370', '0' ),
		'lu' => array( 'Luxembourg', '352', '' ),
		'mo' => array( 'Macao SAR China', '853', '' ),
		'mg' => array( 'Madagascar', '261', '0' ),
		'mw' => array( 'Malawi', '265', '0' ),
		'my' => array( 'Malaysia', '60', '0' ),
		'mv' => array( 'Maldives', '960', '' ),
		'ml' => array( 'Mali', '223', '' ),
		'mt' => array( 'Malta', '356', '' ),
		'mh' => array( 'Marshall Islands', '692', '1' ),
		'mq' => array( 'Martinique', '596', '0' ),
		'mr' => array( 'Mauritania', '222', '' ),
		'mu' => array( 'Mauritius', '230', '' ),
		'yt' => array( 'Mayotte', '262', '0' ),
		'mx' => array( 'Mexico', '52', '' ),
		'fm' => array( 'Micronesia', '691', '' ),
		'md' => array( 'Moldova', '373', '0' ),
		'mc' => array( 'Monaco', '377', '0' ),
		'mn' => array( 'Mongolia', '976', '0' ),
		'me' => array( 'Montenegro', '382', '0' ),
		'ms' => array( 'Montserrat', '1', '1' ),
		'ma' => array( 'Morocco', '212', '0' ),
		'mz' => array( 'Mozambique', '258', '' ),
		'mm' => array( 'Myanmar (Burma)', '95', '0' ),
		'na' => array( 'Namibia', '264', '0' ),
		'nr' => array( 'Nauru', '674', '' ),
		'np' => array( 'Nepal', '977', '0' ),
		'nl' => array( 'Netherlands', '31', '0' ),
		'nc' => array( 'New Caledonia', '687', '' ),
		'nz' => array( 'New Zealand', '64', '0' ),
		'ni' => array( 'Nicaragua', '505', '' ),
		'ne' => array( 'Niger', '227', '' ),
		'ng' => array( 'Nigeria', '234', '0' ),
		'nu' => array( 'Niue', '683', '' ),
		'nf' => array( 'Norfolk Island', '672', '' ),
		'kp' => array( 'North Korea', '850', '0' ),
		'mk' => array( 'North Macedonia', '389', '0' ),
		'mp' => array( 'Northern Mariana Islands', '1', '1' ),
		'no' => array( 'Norway', '47', '' ),
		'om' => array( 'Oman', '968', '' ),
		'pk' => array( 'Pakistan', '92', '0' ),
		'pw' => array( 'Palau', '680', '' ),
		'ps' => array( 'Palestinian Territories', '970', '0' ),
		'pa' => array( 'Panama', '507', '' ),
		'pg' => array( 'Papua New Guinea', '675', '' ),
		'py' => array( 'Paraguay', '595', '0' ),
		'pe' => array( 'Peru', '51', '0' ),
		'ph' => array( 'Philippines', '63', '0' ),
		'pl' => array( 'Poland', '48', '' ),
		'pt' => array( 'Portugal', '351', '' ),
		'pr' => array( 'Puerto Rico', '1', '1' ),
		'qa' => array( 'Qatar', '974', '' ),
		're' => array( 'Réunion', '262', '0' ),
		'ro' => array( 'Romania', '40', '0' ),
		'ru' => array( 'Russia', '7', '8' ),
		'rw' => array( 'Rwanda', '250', '0' ),
		'ws' => array( 'Samoa', '685', '' ),
		'sm' => array( 'San Marino', '378', '' ),
		'sa' => array( 'Saudi Arabia', '966', '0' ),
		'sn' => array( 'Senegal', '221', '' ),
		'rs' => array( 'Serbia', '381', '0' ),
		'sc' => array( 'Seychelles', '248', '' ),
		'sl' => array( 'Sierra Leone', '232', '0' ),
		'sg' => array( 'Singapore', '65', '' ),
		'sx' => array( 'Sint Maarten', '1', '1' ),
		'sk' => array( 'Slovakia', '421', '0' ),
		'si' => array( 'Slovenia', '386', '0' ),
		'sb' => array( 'Solomon Islands', '677', '' ),
		'so' => array( 'Somalia', '252', '0' ),
		'za' => array( 'South Africa', '27', '0' ),
		'kr' => array( 'South Korea', '82', '0' ),
		'ss' => array( 'South Sudan', '211', '0' ),
		'es' => array( 'Spain', '34', '' ),
		'lk' => array( 'Sri Lanka', '94', '0' ),
		'bl' => array( 'St. Barthélemy', '590', '0' ),
		'sh' => array( 'St. Helena', '290', '' ),
		'kn' => array( 'St. Kitts & Nevis', '1', '1' ),
		'lc' => array( 'St. Lucia', '1', '1' ),
		'mf' => array( 'St. Martin', '590', '0' ),
		'pm' => array( 'St. Pierre & Miquelon', '508', '0' ),
		'vc' => array( 'St. Vincent & Grenadines', '1', '1' ),
		'sd' => array( 'Sudan', '249', '0' ),
		'sr' => array( 'Suriname', '597', '' ),
		'sj' => array( 'Svalbard & Jan Mayen', '47', '' ),
		'se' => array( 'Sweden', '46', '0' ),
		'ch' => array( 'Switzerland', '41', '0' ),
		'sy' => array( 'Syria', '963', '0' ),
		'st' => array( 'São Tomé & Príncipe', '239', '' ),
		'tw' => array( 'Taiwan', '886', '0' ),
		'tj' => array( 'Tajikistan', '992', '' ),
		'tz' => array( 'Tanzania', '255', '0' ),
		'th' => array( 'Thailand', '66', '0' ),
		'tl' => array( 'Timor-Leste', '670', '' ),
		'tg' => array( 'Togo', '228', '' ),
		'tk' => array( 'Tokelau', '690', '' ),
		'to' => array( 'Tonga', '676', '' ),
		'tt' => array( 'Trinidad & Tobago', '1', '1' ),
		'tn' => array( 'Tunisia', '216', '' ),
		'tr' => array( 'Turkey', '90', '0' ),
		'tm' => array( 'Turkmenistan', '993', '8' ),
		'tc' => array( 'Turks & Caicos Islands', '1', '1' ),
		'tv' => array( 'Tuvalu', '688', '' ),
		'vi' => array( 'U.S. Virgin Islands', '1', '1' ),
		'ug' => array( 'Uganda', '256', '0' ),
		'ua' => array( 'Ukraine', '380', '0' ),
		'ae' => array( 'United Arab Emirates', '971', '0' ),
		'gb' => array( 'United Kingdom', '44', '0' ),
		'us' => array( 'United States', '1', '1' ),
		'uy' => array( 'Uruguay', '598', '0' ),
		'uz' => array( 'Uzbekistan', '998', '' ),
		'vu' => array( 'Vanuatu', '678', '' ),
		'va' => array( 'Vatican City', '39', '' ),
		've' => array( 'Venezuela', '58', '0' ),
		'vn' => array( 'Vietnam', '84', '0' ),
		'wf' => array( 'Wallis & Futuna', '681', '' ),
		'eh' => array( 'Western Sahara', '212', '0' ),
		'ye' => array( 'Yemen', '967', '0' ),
		'zm' => array( 'Zambia', '260', '0' ),
		'zw' => array( 'Zimbabwe', '263', '0' ),
	);

	/** Most digits a national number has, where the domestic prefix is not 0 (default 10, as in North America). */
	const NATIONAL_DIGITS = array(
		'by' => 9,
		'kz' => 10,
		'mh' => 7,
		'ru' => 10,
		'tm' => 8,
	);

	/** Version of the bundled intl-tel-input library (assets/vendor/intl-tel-input, MIT). */
	const ITI_VERSION = '29.5.10';

	/** @var array<string,string>|null */
	private static $names = null;

	/**
	 * Registers the flag/phone library and Form Studio's phone and country script.
	 */
	public static function register_assets() {
		$vendor = FSTUDIO_URL . 'assets/vendor/intl-tel-input/';
		wp_register_style( 'fstudio-intl-tel-input', $vendor . 'css/intlTelInput.css', array(), self::ITI_VERSION );
		wp_register_script( 'fstudio-intl-tel-input', $vendor . 'js/intlTelInput.js', array(), self::ITI_VERSION, true );
		wp_register_style( 'fstudio-phone', FSTUDIO_URL . 'assets/css/phone.css', array( 'fstudio-intl-tel-input' ), FSTUDIO_VERSION );
		wp_register_script( 'fstudio-phone', FSTUDIO_URL . 'assets/js/phone.js', array( 'fstudio-intl-tel-input' ), FSTUDIO_VERSION, true );
		wp_localize_script( 'fstudio-phone', 'fstudioPhone', self::js_config() );
	}

	/**
	 * Loads them on the current page (call while rendering a form that needs them).
	 */
	public static function enqueue() {
		if ( ! wp_script_is( 'fstudio-phone', 'registered' ) ) {
			self::register_assets();
		}
		wp_enqueue_style( 'fstudio-phone' );
		wp_enqueue_script( 'fstudio-phone' );
	}

	public static function js_config() {
		$locale = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
		return array(
			'locale'      => str_replace( '_', '-', $locale ),
			'siteCountry' => self::site_default(),
			'i18n'        => array(
				'search'    => __( 'Search', 'plugova-form-studio' ),
				'noResults' => __( 'No results found', 'plugova-form-studio' ),
				'countries' => __( 'Countries', 'plugova-form-studio' ),
				'select'    => __( 'Select a country', 'plugova-form-studio' ),
				'phone'     => array(
					'searchPlaceholder'             => __( 'Search', 'plugova-form-studio' ),
					'searchEmptyState'              => __( 'No results found', 'plugova-form-studio' ),
					'noCountrySelected'             => __( 'Select country for phone number', 'plugova-form-studio' ),
					'countryListAriaLabel'          => __( 'List of countries', 'plugova-form-studio' ),
					'clearSearchAriaLabel'          => __( 'Clear search', 'plugova-form-studio' ),
					'closeCountrySelectorAriaLabel' => __( 'Close', 'plugova-form-studio' ),
				),
			),
		);
	}

	/**
	 * Countries as select choices, after an optional first choice.
	 *
	 * @param string $empty Label of the empty first choice ('' for none).
	 * @return array<string,string>
	 */
	public static function choices( $empty = '' ) {
		return ( '' !== $empty ? array( '' => $empty ) : array() ) + self::all();
	}

	/**
	 * Country names in the site language, sorted by name.
	 *
	 * @return array<string,string> code => name.
	 */
	public static function all() {
		if ( null === self::$names ) {
			$locale = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
			$intl   = class_exists( 'Locale' ) && 0 !== strpos( $locale, 'en' );
			$names  = array();
			foreach ( self::DATA as $code => $row ) {
				$local          = $intl ? Locale::getDisplayRegion( '-' . strtoupper( $code ), $locale ) : '';
				$names[ $code ] = $local && strtoupper( $code ) !== $local ? $local : $row[0];
			}
			if ( $intl && class_exists( 'Collator' ) ) {
				$collator = new Collator( $locale );
				uasort( $names, array( $collator, 'compare' ) );
			}
			self::$names = $names;
		}
		return self::$names;
	}

	public static function exists( $code ) {
		return is_string( $code ) && isset( self::DATA[ strtolower( $code ) ] );
	}

	public static function name( $code ) {
		$all = self::all();
		$key = strtolower( (string) $code );
		return isset( $all[ $key ] ) ? $all[ $key ] : '';
	}

	public static function dial( $code ) {
		$key = strtolower( (string) $code );
		return isset( self::DATA[ $key ] ) ? self::DATA[ $key ][1] : '';
	}

	/**
	 * Country code for an English or local country name, or '' when unknown.
	 *
	 * @param string $name Name.
	 * @return string
	 */
	public static function code_for_name( $name ) {
		$name = strtolower( trim( (string) $name ) );
		foreach ( self::all() as $code => $local ) {
			if ( strtolower( $local ) === $name || strtolower( self::DATA[ $code ][0] ) === $name ) {
				return $code;
			}
		}
		return '';
	}

	/**
	 * The site's own country, from its language setting (en_IN → in), or ''.
	 *
	 * @return string
	 */
	public static function site_default() {
		$locale = get_locale();
		if ( preg_match( '/_([A-Z]{2})$/', $locale, $m ) && self::exists( $m[1] ) ) {
			return strtolower( $m[1] );
		}
		return '';
	}

	/**
	 * "+91 98765 43210" from a country and a number as typed. A number typed with
	 * its own "+" prefix is kept as it is.
	 *
	 * @param string $code   Country code.
	 * @param string $number Number as typed.
	 * @return string
	 */
	public static function full_number( $code, $number ) {
		$number = trim( preg_replace( '/[^0-9+().\-\s]/', '', (string) $number ) );
		if ( '' === $number || 0 === strpos( $number, '+' ) ) {
			return $number;
		}
		$dial = self::dial( $code );
		if ( '' === $dial ) {
			return $number;
		}
		// Drop the domestic prefix ("0" in 07911 123456) that is not dialled from abroad;
		// countries without one (Italy) keep their leading 0.
		$code   = strtolower( (string) $code );
		$prefix = self::DATA[ $code ][2];
		$strip  = '' !== $prefix && 0 === strpos( $number, $prefix );
		if ( $strip && '0' !== $prefix ) {
			// A "1" or "8" prefix can also be the first digit of the number itself (St Petersburg is 812…),
			// so it is only a prefix when the number is longer than a number there can be.
			$longest = isset( self::NATIONAL_DIGITS[ $code ] ) ? self::NATIONAL_DIGITS[ $code ] : 10;
			$strip   = strlen( preg_replace( '/\D/', '', $number ) ) > $longest;
		}
		$national = $strip ? ltrim( substr( $number, strlen( $prefix ) ) ) : $number;
		return '+' . $dial . ' ' . $national;
	}
}
