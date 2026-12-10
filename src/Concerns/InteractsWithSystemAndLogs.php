<?php

declare(strict_types=1);

namespace Totoglu\WireConsole\Concerns;

use ProcessWire\ProcessWire;
use Totoglu\Console\Commands\CacheClearCommand;
use Totoglu\Console\Commands\DownCommand;
use Totoglu\Console\Commands\LogClearAllCommand;
use Totoglu\Console\Commands\LogClearCommand;
use Totoglu\Console\Commands\UpCommand;

/**
 * System Maintenance (`down`/`up`), Cache Flush (`cache:clear`/`cache:wire:clear`),
 * Runtime Version Matrix (`version`), and Log/Audit operations for ConsoleRuntime.
 */
trait InteractsWithSystemAndLogs
{
	/**
	 * Build the runtime version matrix (`wire version` equivalent) for PHP, ProcessWire, Database, Inertia, React, Console, and Boost.
	 *
	 * @return array{
	 *   php: string,
	 *   processwire: string,
	 *   database: string,
	 *   inertia: string,
	 *   workspace: string,
	 *   console: string,
	 *   boost: string
	 * }
	 */
	public function getVersionMatrix(): array
	{
		if ($this->versionMatrixCache !== null) {
			return $this->versionMatrixCache;
		}

		$pwVersion = (string) $this->wire()->config->version;
		if ($pwVersion === '') {
			$pwVersion = ProcessWire::versionMajor . '.' . ProcessWire::versionMinor . '.' . ProcessWire::versionRevision;
			$suffix = trim(ProcessWire::versionSuffix);
			if ($suffix !== '') {
				$pwVersion .= '-' . $suffix;
			}
		}

		$dbVersion = '—';
		try {
			$db = $this->wire()->database;
			$attrVersion = $db->getAttribute(\PDO::ATTR_SERVER_VERSION);
			if (is_string($attrVersion) && $attrVersion !== '') {
				$dbVersion = $attrVersion;
			} else {
				$stmt = $db->query('SELECT VERSION()');
				if ($stmt !== false) {
					$rawVer = (string) $stmt->fetchColumn();
					if ($rawVer !== '') {
						$dbVersion = $rawVer;
					}
				}
			}
		} catch (\Throwable) {
			$dbVersion = '—';
		}

		$inertiaVersion = $this->resolveReadableModuleVersion('Inertia');
		$workspaceVersion = $this->resolveReadableModuleVersion('React');

		$packages = $this->getPackagesStatus();
		$consoleVer = is_string($packages['console']['version'] ?? null) ? $packages['console']['version'] : '—';
		$boostVer = is_string($packages['boost']['version'] ?? null) ? $packages['boost']['version'] : '—';

		return $this->versionMatrixCache = [
			'php' => PHP_VERSION,
			'processwire' => $pwVersion,
			'database' => $dbVersion,
			'inertia' => $inertiaVersion,
			'workspace' => $workspaceVersion,
			'console' => $consoleVer,
			'boost' => $boostVer,
		];
	}

	/**
	 * Resolve a human-readable semantic version string (e.g. "2.1.3" instead of "213") for an installed ProcessWire module.
	 */
	protected function resolveReadableModuleVersion(string $moduleName): string
	{
		try {
			$modules = $this->wire()->modules;
			$info = $modules->getModuleInfoVerbose($moduleName);
			if (!is_array($info) || (($info['version'] ?? 0) === 0 && empty($info['versionStr']))) {
				$staticInfo = $modules->getModuleInfo($moduleName);
				if (is_array($staticInfo)) {
					$info = is_array($info) ? array_merge($info, $staticInfo) : $staticInfo;
				}
			}
			if (is_array($info)) {
				if (isset($info['versionStr']) && is_string($info['versionStr']) && $info['versionStr'] !== '' && $info['versionStr'] !== '0.0.0') {
					return $info['versionStr'];
				}
				if (isset($info['version'])) {
					$raw = $info['version'];
					if (is_int($raw) || (is_string($raw) && ctype_digit($raw))) {
						if ((int) $raw > 0) {
							return $modules->formatVersion((int) $raw);
						}
					}
					if (is_string($raw) && $raw !== '' && $raw !== '0') {
						return $raw;
					}
				}
			}
		} catch (\Throwable) {
			// Fall through
		}

		return '—';
	}

	/**
	 * Resolve path to site/down.json maintenance flag file.
	 */
	public function getMaintenanceFilePath(): string
	{
		$sitePath = (string) $this->wire()->config->paths->site;
		if ($sitePath === '') {
			$sitePath = $this->getProjectRootPath() . 'site/';
		}

		return rtrim(str_replace('\\', '/', $sitePath), '/') . '/down.json';
	}

	/**
	 * Inspect current application maintenance mode status (`site/down.json`).
	 *
	 * @return array{
	 *   isDown: bool,
	 *   file: string,
	 *   status: int,
	 *   retry: ?int,
	 *   redirect: ?string,
	 *   hasSecret: bool,
	 *   sinceFormatted: ?string
	 * }
	 */
	public function getMaintenanceStatus(): array
	{
		$file = $this->getMaintenanceFilePath();
		if (is_link($file) || !is_file($file)) {
			return [
				'isDown' => false,
				'file' => $file,
				'status' => 200,
				'retry' => null,
				'redirect' => null,
				'hasSecret' => false,
				'sinceFormatted' => null,
			];
		}

		$raw = @file_get_contents($file);
		$data = is_string($raw) ? json_decode($raw, true) : null;
		if (!is_array($data)) {
			$data = [];
		}

		$time = isset($data['time']) ? (int) $data['time'] : (int) (@filemtime($file) ?: 0);

		return [
			'isDown' => true,
			'file' => $file,
			'status' => isset($data['status']) ? (int) $data['status'] : 503,
			'retry' => isset($data['retry']) && $data['retry'] !== '' ? (int) $data['retry'] : null,
			'redirect' => isset($data['redirect']) && is_string($data['redirect']) && $data['redirect'] !== '' ? $data['redirect'] : null,
			'hasSecret' => isset($data['secret']) && is_string($data['secret']) && $data['secret'] !== '',
			'sinceFormatted' => $time > 0 ? date('Y-m-d H:i:s', $time) : null,
		];
	}

	/**
	 * Put the application into maintenance mode (`site/down.json`) by delegating to `DownCommand`.
	 *
	 * @return array{ok: bool, message: string}
	 */
	public function enableMaintenanceMode(?string $secret = null, ?int $retry = null, int $status = 503, ?string $redirect = null): array
	{
		if ($this->isDemoMode()) {
			return [
				'ok' => false,
				'message' => 'This action is disabled in demo mode.',
			];
		}

		$file = $this->getMaintenanceFilePath();
		if (is_link($file)) {
			return [
				'ok' => false,
				'message' => $this->_('Refusing to write maintenance flag through a symbolic link.'),
			];
		}

		$cleanStatus = in_array($status, [503, 500, 404, 302, 307], true) ? $status : 503;

		if (is_file($file) && $this->isConsolePackageAvailable()) {
			$this->runConsoleCommandInProcess(UpCommand::class);
		}

		$parameters = [
			'--status' => (string) $cleanStatus,
		];
		if ($secret !== null && trim($secret) !== '') {
			$parameters['--secret'] = trim($secret);
		}
		if ($retry !== null && $retry > 0) {
			$parameters['--retry'] = (string) $retry;
		}
		if ($redirect !== null && trim($redirect) !== '') {
			$parameters['--redirect'] = trim($redirect);
		}

		$res = $this->runConsoleCommandInProcess(DownCommand::class, $parameters);
		if (!$res['ok']) {
			return [
				'ok' => false,
				'message' => (string) ($res['error']['message'] ?? $this->_('Failed to write site/down.json maintenance file.')),
			];
		}

		clearstatcache(true, $file);
		if (!is_link($file) && is_file($file)) {
			$this->wire()->files->chmod($file, false, '0600');
		}

		if ($secret !== null && trim($secret) !== '') {
			$this->wire()->session->set('maintenance_secret', trim($secret));
		}

		return [
			'ok' => true,
			'message' => $this->_('Application is now in maintenance mode (site/down.json created).'),
		];
	}

	/**
	 * Bring the application out of maintenance mode by delegating to `UpCommand`.
	 *
	 * @return array{ok: bool, message: string}
	 */
	public function disableMaintenanceMode(): array
	{
		if ($this->isDemoMode()) {
			return [
				'ok' => false,
				'message' => 'This action is disabled in demo mode.',
			];
		}

		$file = $this->getMaintenanceFilePath();
		if (!file_exists($file) && !is_link($file)) {
			return [
				'ok' => true,
				'message' => $this->_('Application is already live.'),
			];
		}

		$res = $this->runConsoleCommandInProcess(UpCommand::class);
		clearstatcache(true, $file);
		if ($res['ok'] && !file_exists($file) && !is_link($file)) {
			return [
				'ok' => true,
				'message' => $this->_('Application is now live (site/down.json removed).'),
			];
		}

		return [
			'ok' => false,
			'message' => (string) ($res['error']['message'] ?? $this->_('Failed to remove site/down.json.')),
		];
	}

	/**
	 * Clear ProcessWire module cache, FileCompiler cache, WireCache entries, or refresh module registry (`cache:clear` / `$cache->deleteAll()` / `module:refresh`).
	 *
	 * @param string $mode 'all', 'core', 'wire' (WireCache only), or 'modules' (Modules::refresh)
	 * @return array{ok: bool, cleared: list<string>, message: string}
	 */
	public function clearSystemCaches(string $mode = 'all'): array
	{
		if ($this->isDemoMode()) {
			return [
				'ok' => false,
				'cleared' => [],
				'message' => 'This action is disabled in demo mode.',
			];
		}

		$resolvedMode = strtolower(trim($mode));
		if (!in_array($resolvedMode, ['all', 'core', 'wire', 'modules'], true)) {
			$resolvedMode = 'all';
		}

		$cleared = [];

		try {
			if ($resolvedMode === 'modules') {
				try {
					$this->wire()->modules->refresh();
				} catch (\Error) {
					$this->wire()->cache->delete('Modules.*');
				}
				$cleared[] = 'ModulesRegistry';
			}

			if ($resolvedMode === 'all' || $resolvedMode === 'core') {
				$res = $this->runConsoleCommandInProcess(CacheClearCommand::class);
				if (!$res['ok']) {
					return [
						'ok' => false,
						'cleared' => $cleared,
						'message' => (string) ($res['error']['message'] ?? $this->_('Failed to clear core caches.')),
					];
				}
				$cmdCleared = isset($res['data']['cleared']) && is_array($res['data']['cleared'])
					? array_values(array_map('strval', $res['data']['cleared']))
					: ['Modules', 'FileCompiler'];
				foreach ($cmdCleared as $item) {
					$cleared[] = $item;
				}
			}

			if ($resolvedMode === 'all' || $resolvedMode === 'wire') {
				$this->wire()->cache->deleteAll();
				$cleared[] = 'WireCache';
			}

			return [
				'ok' => true,
				'cleared' => $cleared,
				'message' => sprintf($this->_('Cleared caches: %s.'), implode(', ', $cleared)),
			];
		} catch (\Throwable $e) {
			return [
				'ok' => false,
				'cleared' => $cleared,
				'message' => $e->getMessage(),
			];
		}
	}

	/**
	 * List available ProcessWire log files ordered by modification time (with wire-console-audit prioritized).
	 *
	 * @return list<array{name: string, sizeBytes: int, sizeFormatted: string, modified: int, modifiedFormatted: string, isAudit: bool}>
	 */
	public function getLogChannels(): array
	{
		$logs = $this->wire()->log->getLogs(true);
		if (!is_array($logs) || $logs === []) {
			return [];
		}

		$items = [];
		foreach ($logs as $key => $logInfo) {
			if (!is_array($logInfo)) {
				continue;
			}
			$channelName = isset($logInfo['name']) && is_string($logInfo['name']) && $logInfo['name'] !== ''
				? $logInfo['name']
				: (string) $key;
			$filePath = isset($logInfo['file']) && is_string($logInfo['file']) ? $logInfo['file'] : '';
			if ($filePath !== '' && is_link($filePath)) {
				continue;
			}

			$sizeBytes = isset($logInfo['size']) ? (int) $logInfo['size'] : 0;
			$mtime = isset($logInfo['modified']) ? (int) $logInfo['modified'] : 0;

			$items[] = [
				'name' => $channelName,
				'sizeBytes' => $sizeBytes,
				'sizeFormatted' => $this->formatBytes($sizeBytes),
				'modified' => $mtime,
				'modifiedFormatted' => $mtime > 0 ? date('Y-m-d H:i:s', $mtime) : '—',
				'isAudit' => $channelName === self::LOG_CHANNEL,
			];
		}

		usort($items, static function (array $a, array $b): int {
			if ($a['name'] === self::LOG_CHANNEL) {
				return -1;
			}
			if ($b['name'] === self::LOG_CHANNEL) {
				return 1;
			}

			return $b['modified'] <=> $a['modified'];
		});

		return $items;
	}

	/**
	 * Sanitize a log channel identifier (`[a-z0-9_-]+` without leading/trailing dots).
	 */
	protected function sanitizeLogChannelName(string $channelName): string
	{
		$cleanName = $this->wire()->sanitizer->name((string) preg_replace('/\.txt$/i', '', basename(trim($channelName))));
		if ($cleanName === '' || str_starts_with($cleanName, '.') || str_ends_with($cleanName, '.')) {
			return '';
		}

		return $cleanName;
	}

	/**
	 * Verify that a sanitized log channel resolves to a regular `.txt` file strictly inside `$logsDir`.
	 */
	protected function resolveVerifiedLogFilePath(string $logsDir, string $cleanName): ?string
	{
		if ($logsDir === '' || $cleanName === '') {
			return null;
		}

		$filePath = rtrim($logsDir, '/') . '/' . $cleanName . '.txt';
		$realLogsDir = realpath($logsDir);
		$realFilePath = is_link($filePath) ? false : realpath($filePath);
		if (
			$realLogsDir === false
			|| $realFilePath === false
			|| !is_file($realFilePath)
			|| !str_starts_with(str_replace('\\', '/', $realFilePath), rtrim(str_replace('\\', '/', $realLogsDir), '/') . '/')
		) {
			return null;
		}

		return $realFilePath;
	}

	/**
	 * Read recent entries from a ProcessWire log channel, optionally filtered by a case-insensitive substring search.
	 * Automatically parses JSON audit payloads into structured `audit` metadata.
	 *
	 * @return list<array{
	 *   date: string,
	 *   user: string,
	 *   url: string,
	 *   text: string,
	 *   audit: ?array{action: string, status: string, ip: string, contextFormatted: string}
	 * }>
	 */
	public function readLogEntries(string $channelName, int $limit = 50, string $search = ''): array
	{
		$logsDir = (string) $this->wire()->config->paths->logs;
		$cleanName = $this->sanitizeLogChannelName($channelName);
		if ($this->resolveVerifiedLogFilePath($logsDir, $cleanName) === null) {
			return [];
		}

		$log = $this->wire()->log;
		$clampedLimit = max(1, min(250, $limit));
		$cleanSearch = trim($search);
		$fetchLimit = $cleanSearch !== '' ? max($clampedLimit, 250) : $clampedLimit;

		try {
			$rawEntries = $log->getEntries($cleanName, ['limit' => $fetchLimit]);
			if (!is_array($rawEntries)) {
				return [];
			}

			$entries = [];
			foreach ($rawEntries as $entry) {
				if (!is_array($entry)) {
					continue;
				}
				$date = (string) ($entry['date'] ?? '');
				$user = (string) ($entry['user'] ?? '');
				$url = (string) ($entry['url'] ?? '');
				$text = (string) ($entry['text'] ?? '');

				if ($cleanSearch !== '') {
					$haystack = $text . ' ' . $user . ' ' . $url . ' ' . $date;
					if (mb_stripos($haystack, $cleanSearch, 0, 'UTF-8') === false) {
						continue;
					}
				}

				$auditMeta = null;
				$trimmedText = trim($text);
				if (str_starts_with($trimmedText, '{') && str_ends_with($trimmedText, '}')) {
					$decoded = json_decode($trimmedText, true);
					if (is_array($decoded) && isset($decoded['action'], $decoded['status']) && is_string($decoded['action']) && is_string($decoded['status'])) {
						$ctx = isset($decoded['context']) && is_array($decoded['context']) ? $decoded['context'] : [];
						$ctxJson = $ctx !== []
							? (string) (json_encode($ctx, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}')
							: '';
						$auditMeta = [
							'action' => $decoded['action'],
							'status' => $decoded['status'],
							'ip' => isset($decoded['ip']) && is_string($decoded['ip']) ? $decoded['ip'] : '',
							'contextFormatted' => $ctxJson,
						];
					}
				}

				$entries[] = [
					'date' => $date,
					'user' => $user,
					'url' => $url,
					'text' => $text,
					'audit' => $auditMeta,
				];

				if (count($entries) >= $clampedLimit) {
					break;
				}
			}

			return $entries;
		} catch (\Throwable) {
			return [];
		}
	}

	/**
	 * Clear a specific ProcessWire log file by delegating to `LogClearCommand`.
	 *
	 * @return array{ok: bool, message: string}
	 */
	public function clearLogChannel(string $channelName): array
	{
		if ($this->isDemoMode()) {
			return [
				'ok' => false,
				'message' => 'This action is disabled in demo mode.',
			];
		}

		$logsDir = (string) $this->wire()->config->paths->logs;
		if ($logsDir === '') {
			return [
				'ok' => false,
				'message' => $this->_('Log directory is unavailable.'),
			];
		}

		$cleanName = $this->sanitizeLogChannelName($channelName);
		if ($cleanName === '') {
			return [
				'ok' => false,
				'message' => $this->_('Invalid log channel name.'),
			];
		}

		if ($this->resolveVerifiedLogFilePath($logsDir, $cleanName) === null) {
			return [
				'ok' => false,
				'message' => sprintf($this->_('Log file "%s" does not exist.'), $cleanName),
			];
		}

		$result = $this->runConsoleCommandInProcess(LogClearCommand::class, [
			'name' => [$cleanName],
			'--force' => true,
		]);
		if (!$result['ok']) {
			return [
				'ok' => false,
				'message' => sprintf($this->_('Failed to clear log channel "%s".'), $cleanName),
			];
		}

		return [
			'ok' => true,
			'message' => sprintf($this->_('Cleared log channel "%s".'), $cleanName),
		];
	}

	/**
	 * Clear all ProcessWire log files by delegating to `LogClearAllCommand`.
	 *
	 * @return array{ok: bool, clearedCount: int, message: string}
	 */
	public function clearAllLogChannels(): array
	{
		if ($this->isDemoMode()) {
			return [
				'ok' => false,
				'clearedCount' => 0,
				'message' => 'This action is disabled in demo mode.',
			];
		}

		$logsDir = (string) $this->wire()->config->paths->logs;
		if ($logsDir === '' || !is_dir($logsDir)) {
			return [
				'ok' => false,
				'clearedCount' => 0,
				'message' => $this->_('Log directory is unavailable.'),
			];
		}

		$files = glob(rtrim($logsDir, '/') . '/*.txt');
		if (!is_array($files) || $files === []) {
			return [
				'ok' => true,
				'clearedCount' => 0,
				'message' => $this->_('No log files found to clear.'),
			];
		}

		$result = $this->runConsoleCommandInProcess(LogClearAllCommand::class, [
			'--force' => true,
		]);
		if (!$result['ok']) {
			return [
				'ok' => false,
				'clearedCount' => 0,
				'message' => (string) ($result['error']['message'] ?? $this->_('Log directory is unavailable.')),
			];
		}

		$data = $result['data'];
		if (is_int($data['cleared'] ?? null)) {
			$clearedCount = $data['cleared'];
		} elseif (is_array($data['channels'] ?? null)) {
			$clearedCount = count(array_filter($data['channels'], static fn(mixed $val): bool => $val === true));
		} else {
			$clearedCount = 0;
		}

		return [
			'ok' => true,
			'clearedCount' => $clearedCount,
			'message' => sprintf($this->_('Cleared %d log channel(s).'), $clearedCount),
		];
	}
}
