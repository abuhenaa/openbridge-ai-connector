<?php
/**
 * Build a clean WordPress.org release ZIP respecting `.distignore`.
 *
 * Usage: composer zip
 *
 * @package OpenBridgeAiConnector
 */

declare(strict_types=1);

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}

if ( ! class_exists( 'ZipArchive' ) ) {
	fwrite( STDERR, "Error: PHP ZipArchive extension is required.\n" );
	exit( 1 );
}

$root_dir    = dirname( __DIR__ );
$slug        = basename( $root_dir );
$plugin_file = $root_dir . DIRECTORY_SEPARATOR . $slug . '.php';

if ( ! is_file( $plugin_file ) ) {
	fwrite( STDERR, "Error: Main plugin file not found at {$plugin_file}\n" );
	exit( 1 );
}

$plugin_contents = (string) file_get_contents( $plugin_file );
$version         = '1.0.0';
if ( preg_match( '/^\s*\*\s*Version:\s*([^\r\n]+)/m', $plugin_contents, $matches ) ) {
	$version = trim( $matches[1] );
}

// Parse .distignore patterns.
$ignore_patterns = array( '.git', '.distignore', 'dist', 'bin' );
$distignore_file = $root_dir . DIRECTORY_SEPARATOR . '.distignore';
if ( is_file( $distignore_file ) ) {
	$lines = file( $distignore_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES );
	if ( is_array( $lines ) ) {
		foreach ( $lines as $line ) {
			$trimmed = trim( $line );
			if ( '' === $trimmed || str_starts_with( $trimmed, '#' ) ) {
				continue;
			}
			$ignore_patterns[] = rtrim( str_replace( '\\', '/', $trimmed ), '/' );
		}
	}
}
$ignore_patterns = array_values( array_unique( $ignore_patterns ) );

/**
 * Determine whether a relative UNIX path matches any `.distignore` rule.
 *
 * @param string        $rel_path Relative path using forward slashes.
 * @param array<string> $patterns Normalized ignore patterns.
 */
function openbridge_build_is_ignored( string $rel_path, array $patterns ): bool {
	$rel_path = ltrim( str_replace( '\\', '/', $rel_path ), '/' );
	$segments = explode( '/', $rel_path );
	$basename = end( $segments );

	foreach ( $patterns as $pattern ) {
		$clean = ltrim( $pattern, '/' );

		// Exact path or directory prefix match.
		if ( $rel_path === $clean || str_starts_with( $rel_path, $clean . '/' ) ) {
			return true;
		}

		// Top-level segment match (e.g. "vendor", "tests", ".git").
		if ( ! str_contains( $clean, '/' ) && in_array( $clean, $segments, true ) ) {
			return true;
		}

		// Glob pattern match against full path or basename (e.g. "*.zip").
		if ( fnmatch( $clean, $rel_path ) || ( is_string( $basename ) && fnmatch( $clean, $basename ) ) ) {
			return true;
		}
	}

	return false;
}

$dist_dir = $root_dir . DIRECTORY_SEPARATOR . 'dist';
if ( ! is_dir( $dist_dir ) && ! mkdir( $dist_dir, 0755, true ) && ! is_dir( $dist_dir ) ) {
	fwrite( STDERR, "Error: Could not create dist directory: {$dist_dir}\n" );
	exit( 1 );
}

$zip_path = $dist_dir . DIRECTORY_SEPARATOR . "{$slug}-{$version}.zip";
if ( is_file( $zip_path ) ) {
	unlink( $zip_path );
}

$zip = new ZipArchive();
if ( true !== $zip->open( $zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
	fwrite( STDERR, "Error: Could not create ZIP archive at {$zip_path}\n" );
	exit( 1 );
}

$directory_iterator = new RecursiveDirectoryIterator(
	$root_dir,
	FilesystemIterator::SKIP_DOTS
);

$filter_iterator = new RecursiveCallbackFilterIterator(
	$directory_iterator,
	static function ( SplFileInfo $current ) use ( $root_dir, $ignore_patterns ): bool {
		$rel = substr( $current->getPathname(), strlen( $root_dir ) + 1 );
		return ! openbridge_build_is_ignored( $rel, $ignore_patterns );
	}
);

$files = new RecursiveIteratorIterator(
	$filter_iterator,
	RecursiveIteratorIterator::LEAVES_ONLY
);

$count = 0;
foreach ( $files as $file ) {
	/** @var SplFileInfo $file */
	if ( ! $file->isFile() ) {
		continue;
	}

	$rel        = ltrim( str_replace( '\\', '/', substr( $file->getPathname(), strlen( $root_dir ) + 1 ) ), '/' );
	$entry_name = "{$slug}/{$rel}";

	$zip->addFile( $file->getPathname(), $entry_name );
	++$count;
}

$zip->close();

$size_kb = round( ( (int) filesize( $zip_path ) ) / 1024, 1 );
echo "Created {$zip_path} ({$count} files, {$size_kb} KB)\n";
