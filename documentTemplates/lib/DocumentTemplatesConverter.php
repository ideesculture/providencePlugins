<?php
/**
 * Converts a .docx to PDF with LibreOffice, without interface. The preview and the final document go
 * through the same conversion, so the preview is the document. The fonts of the template must be
 * installed on the server, or LibreOffice replaces them.
 */
class DocumentTemplatesConverter {
	# -------------------------------------------------------
	/** Path of the LibreOffice binary, null when none is found */
	public static function binary(string $configured='') : ?string {
		foreach(array_filter([$configured, '/usr/bin/soffice', '/usr/bin/libreoffice', '/usr/local/bin/soffice', '/opt/libreoffice/program/soffice']) as $path) {
			if (@is_executable($path)) { return $path; }
		}
		return null;
	}
	# -------------------------------------------------------
	/**
	 * Returns the path of the PDF, written next to the .docx, or null. $error receives what LibreOffice said.
	 * Each conversion gets a profile directory of its own: the web server has no home directory to
	 * write to, and two conversions sharing a profile block each other.
	 */
	public static function toPdf(string $docx_path, string $configured='', int $timeout=120, ?string &$error=null) : ?string {
		if (!($binary = self::binary($configured))) { $error = 'LibreOffice not found'; return null; }
		// LibreOffice waits for ever on a profile given as a relative path
		if (!($docx_path = realpath($docx_path))) { $error = 'file not found'; return null; }
		$dir = dirname($docx_path);
		$profile = $dir.'/lo_profile_'.bin2hex(random_bytes(4));
		$command = 'timeout '.(int)$timeout.' '.escapeshellarg($binary).' --headless --norestore --nolockcheck '
			.escapeshellarg('-env:UserInstallation=file://'.$profile).' --convert-to pdf --outdir '.escapeshellarg($dir).' '.escapeshellarg($docx_path).' 2>&1';
		$output = [];
		@exec('HOME='.escapeshellarg($dir).' '.$command, $output, $status);
		self::removeDirectory($profile);
		$pdf = preg_replace('/\.docx$/i', '', $docx_path).'.pdf';
		if (($status !== 0) || !file_exists($pdf) || !filesize($pdf)) { $error = trim(join(' ', $output)) ?: 'conversion failed (status '.$status.')'; return null; }
		return $pdf;
	}
	# -------------------------------------------------------
	public static function removeDirectory(string $dir) : void {
		if (!is_dir($dir) || is_link($dir)) { return; }
		foreach(scandir($dir) as $entry) {
			if (($entry === '.') || ($entry === '..')) { continue; }
			$path = $dir.'/'.$entry;
			(is_dir($path) && !is_link($path)) ? self::removeDirectory($path) : @unlink($path);
		}
		@rmdir($dir);
	}
	# -------------------------------------------------------
}
