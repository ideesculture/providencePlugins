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
	 * Fonts a Word file asks for that the server would replace by an unrelated one when making the PDF.
	 * A font replaced by its metric-compatible twin (Calibri by Carlito...) is not reported.
	 *
	 * @return array [asked font => font used instead]
	 */
	public static function missingFonts(string $docx_content) : array {
		if (!is_executable('/usr/bin/fc-match')) { return []; }
		$file = tempnam(sys_get_temp_dir(), 'fnt');
		file_put_contents($file, $docx_content);
		$zip = new ZipArchive(); $xml = '';
		if ($zip->open($file) === true) {
			for($i = 0; $i < $zip->numFiles; $i++) {
				$name = (string)$zip->getNameIndex($i);
				if (preg_match('!^word/(document|header\d*|footer\d*|styles)\.xml$!', $name)) { $xml .= (string)$zip->getFromIndex($i); }
			}
			$zip->close();
		}
		@unlink($file);
		if (!preg_match_all('/w:(?:ascii|hAnsi)="([^"]+)"/', $xml, $m)) { return []; }
		$twins = ['calibri' => 'carlito', 'cambria' => 'caladea', 'arial' => 'liberation sans', 'helvetica' => 'liberation sans', 'times new roman' => 'liberation serif', 'courier new' => 'liberation mono', 'courier' => 'nimbus mono ps', 'symbol' => 'opensymbol'];
		$missing = [];
		foreach(array_unique($m[1]) as $font) {
			$font = html_entity_decode($font, ENT_QUOTES | ENT_XML1);
			$used = trim((string)@shell_exec('/usr/bin/fc-match -f '.escapeshellarg('%{family[0]}').' '.escapeshellarg($font).' 2>/dev/null'));
			if ($used === '') { continue; }
			$asked = mb_strtolower($font); $got = mb_strtolower($used);
			if (($asked === $got) || (($twins[$asked] ?? null) === $got)) { continue; }
			$missing[$font] = $used;
		}
		return $missing;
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
