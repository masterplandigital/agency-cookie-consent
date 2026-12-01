<?php
// Writes dist/update.json for the version in the plugin header: php tools/make-manifest.php
// The manifest is what gets signed. Sites only trust its checksum once the signature checks out.
$root    = dirname( __DIR__ );
$main    = file_get_contents( "$root/agency-cookie-consent/agency-cookie-consent.php" );
$readme  = file_get_contents( "$root/agency-cookie-consent/readme.txt" );
$header  = function ( $name, $text ) {
	return preg_match( '/^[ \t\/*#@]*' . preg_quote( $name, '/' ) . ':\s*(.+)$/mi', $text, $m ) ? trim( $m[1] ) : '';
};
$version = $header( 'Version', $main );
$zip     = "$root/dist/agency-cookie-consent-$version.zip";
if ( ! preg_match( '/^\d+\.\d+\.\d+$/', $version ) || ! is_file( $zip ) ) {
	fwrite( STDERR, "Build the zip first (version '$version').\n" );
	exit( 1 );
}
if ( $header( 'Stable tag', $readme ) !== $version ) {
	fwrite( STDERR, "readme.txt Stable tag does not match $version.\n" );
	exit( 1 );
}
if ( ! preg_match( '/^= ' . preg_quote( $version, '/' ) . ' =\s*\n(.*?)(?=^= |\z)/ms', $readme, $cl ) ) {
	fwrite( STDERR, "readme.txt has no changelog entry for $version.\n" );
	exit( 1 );
}
$manifest = array(
	'slug'         => 'agency-cookie-consent',
	'version'      => $version,
	'package'      => "https://github.com/masterplandigital/agency-cookie-consent/releases/download/v$version/agency-cookie-consent-$version.zip",
	'sha256'       => hash_file( 'sha256', $zip ),
	'size'         => filesize( $zip ),
	'requires'     => $header( 'Requires at least', $main ),
	'requires_php' => $header( 'Requires PHP', $main ),
	'tested'       => $header( 'Tested up to', $readme ),
	'released'     => gmdate( 'Y-m-d H:i:s' ) . ' GMT',
	'changelog'    => trim( $cl[1] ),
);
file_put_contents( "$root/dist/update.json", json_encode( $manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n" );
echo "Wrote dist/update.json for $version (sha256 {$manifest['sha256']})\n";
