<?php
/**
 * Build the distributable plugin ZIP with forward-slash entry names.
 *
 * Usage: php bin/build-zip.php [output-path]
 *
 * @package ARD_AI_Catalog
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

$root        = dirname( __DIR__ );
$plugin_file = $root . '/ard-ai-catalog.php';
$header      = file_get_contents( $plugin_file, false, null, 0, 8192 );
if ( ! is_string( $header ) || ! preg_match( '/^\s*\*\s*Version:\s*([0-9A-Za-z.\-]+)/m', $header, $matches ) ) {
	fwrite( STDERR, "Could not read the plugin version from ard-ai-catalog.php.\n" );
	exit( 1 );
}

$version = $matches[1];
$slug    = 'ard-ai-catalog';
$out     = isset( $argv[1] ) ? $argv[1] : $root . '/dist/' . $slug . '-' . $version . '.zip';

if ( ! is_dir( dirname( $out ) ) && ! mkdir( dirname( $out ), 0777, true ) && ! is_dir( dirname( $out ) ) ) {
	fwrite( STDERR, "Could not create the output directory.\n" );
	exit( 1 );
}
if ( file_exists( $out ) ) {
	unlink( $out );
}

/*
 * Everything here is excluded from the installable ZIP. Note that this is
 * deliberately different from .distignore (which lists files excluded from
 * distribution, without the build tooling).
 */
$exclude_top = array( '.git', '.github', '.gitignore', '.distignore', 'README.md', 'bin', 'dist', 'tests' );

$zip = new ZipArchive();
if ( true !== $zip->open( $out, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
	fwrite( STDERR, "Could not create {$out}.\n" );
	exit( 1 );
}

$iterator = new RecursiveIteratorIterator(
	new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS )
);
$count    = 0;

foreach ( $iterator as $file ) {
	if ( ! $file->isFile() ) {
		continue;
	}

	$path = $file->getPathname();
	$rel  = str_replace( '\\', '/', substr( $path, strlen( $root ) + 1 ) );
	$top  = strtok( $rel, '/' );

	if ( in_array( $top, $exclude_top, true ) ) {
		continue;
	}
	if ( '.zip' === strtolower( substr( $rel, -4 ) ) ) {
		continue;
	}

	// The local name uses "/" so the archive is valid on Linux and in Playground.
	$zip->addFile( $path, $slug . '/' . $rel );
	$count++;
}

$zip->close();

echo "Built {$out} with {$count} files (version {$version}).\n";
