<?php
/**
 * Produces a document: the Word file of a template version, filled from a record, then converted to
 * PDF when asked. The preview, the document downloaded from a record and the document produced in the
 * background all come from here.
 */
class DocumentTemplatesGenerator {
	# -------------------------------------------------------
	const MIME = ['pdf' => 'application/pdf', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'];
	# -------------------------------------------------------
	/** Name of the file handed to the user, from the template name and the record identifier */
	public static function fileName(array $template, BaseModel $t_record, string $format) : string {
		$idno = $t_record->hasField('idno') ? (string)$t_record->get('idno') : (string)$t_record->getPrimaryKey();
		$name = trim(preg_replace('/[^\p{L}\p{N}._-]+/u', '_', $template['name'].'_'.$idno), '_');
		return ($name ?: 'document').'.'.$format;
	}
	# -------------------------------------------------------
	/**
	 * Returns ['ok' => bool, 'path' => file produced, 'dir' => its directory (to remove once sent),
	 * 'name' => download name, 'mime' => ..., 'error' => text when not ok]
	 */
	public static function generate(DocumentTemplatesConfig $config, array $template, array $version, BaseModel $t_record, string $format, $t_user=null) : array {
		$format = ($format === 'docx') ? 'docx' : 'pdf';
		$dir = $config->workDirectory().'/'.date('Ymd_His').'_'.bin2hex(random_bytes(5));
		if (!@mkdir($dir, 0770, true)) { return ['ok' => false, 'error' => 'work directory not writable']; }
		$source = $dir.'/template.docx'; $filled = $dir.'/document.docx';
		file_put_contents($source, $version['content']);
		$merger = new DocxMerger($source);
		$resolver = new DocumentTemplatesResolver($t_record, $t_user, (string)($config->get('date_format') ?: 'd/m/Y'), is_array($follows = $config->get('field_access_follows')) ? $follows : []);
		$note = function() use ($resolver) {
			$withheld = $resolver->withheld();
			return sizeof($withheld) ? IdC::_t('Not shown in this document, your access rights do not cover it: %1.', join(', ', $withheld)) : '';
		};
		if (!$merger->merge($resolver, $filled, $note)) {
			DocumentTemplatesConverter::removeDirectory($dir);
			return ['ok' => false, 'error' => 'template unreadable'];
		}
		@unlink($source);
		$path = $filled;
		if ($format === 'pdf') {
			$error = null;
			$path = DocumentTemplatesConverter::toPdf($filled, (string)$config->get('soffice_path'), (int)($config->get('conversion_timeout') ?: 120), $error);
			if (!$path) {
				DocumentTemplatesConverter::removeDirectory($dir);
				return ['ok' => false, 'error' => 'PDF conversion: '.$error];
			}
		}
		return ['ok' => true, 'path' => $path, 'dir' => $dir, 'name' => self::fileName($template, $t_record, $format), 'mime' => self::MIME[$format]];
	}
	# -------------------------------------------------------
	/** Produces the documents waiting in the background, and removes those kept long enough */
	public static function runJobs(DocumentTemplatesConfig $config) : array {
		$done = 0; $failed = 0;
		foreach(DocumentTemplatesStore::queuedJobs((int)($config->get('jobs_per_run') ?: 5)) as $job) {
			DocumentTemplatesStore::updateJob((int)$job['job_id'], ['status' => 'running', 'started_on' => time()]);
			$result = ['ok' => false, 'error' => 'template or record not found'];
			try {
				$template = DocumentTemplatesStore::template((int)$job['template_id']);
				$version = $template ? DocumentTemplatesStore::version((int)$job['template_id'], (int)$job['version_id']) : null;
				$t_record = Datamodel::getInstance((int)$job['table_num'], false);
				$t_user = $job['user_id'] ? new ca_users((int)$job['user_id']) : null;
				if ($template && $version && $t_record && $t_record->load((int)$job['row_id'])) {
					$result = self::generate($config, $template, $version, $t_record, (string)$job['format'], $t_user);
				}
			} catch (Throwable $e) {
				$result = ['ok' => false, 'error' => $e->getMessage()];
			}
			if ($result['ok']) {
				$done++;
				DocumentTemplatesStore::updateJob((int)$job['job_id'], ['status' => 'done', 'finished_on' => time(), 'result_path' => $result['path'], 'result_name' => $result['name']]);
			} else {
				$failed++;
				DocumentTemplatesStore::updateJob((int)$job['job_id'], ['status' => 'error', 'finished_on' => time(), 'message' => (string)$result['error']]);
			}
		}
		$work = realpath($config->workDirectory());
		foreach(DocumentTemplatesStore::expiredJobs((int)($config->get('keep_results_hours') ?: 48)) as $job) {
			$dir = realpath(dirname((string)$job['result_path']));
			if ($dir && $work && (strpos($dir, $work.'/') === 0)) { DocumentTemplatesConverter::removeDirectory($dir); }
			DocumentTemplatesStore::updateJob((int)$job['job_id'], ['status' => 'expired', 'result_path' => null]);
		}
		return ['done' => $done, 'failed' => $failed];
	}
	# -------------------------------------------------------
}
