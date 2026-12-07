<?php

declare(strict_types=1);

namespace ProcessWire;

use Totoglu\WireConsole\ConsoleRuntime;

/**
 * Aegean Voyages (aegeanvoyages.example)
 * Inspect recent wire-console-audit entries and verify zero failed queue jobs before deploy.
 */
$runtime = ConsoleRuntime::make($wire);

if (!$runtime->userCanView(ProcessWireConsole::PERMISSION_LOGS)) {
	throw new WirePermissionException('wire-console-logs permission is required.');
}

$auditEntries = $runtime->readLogEntries(ConsoleRuntime::LOG_CHANNEL, 25);
$queueStatus = $runtime->getQueuesStatus(20);

$failedCount = (int) ($queueStatus['failedCount'] ?? 0);
if ($failedCount > 0) {
	$wire->log->save('deploy-checks', "Warning: {$failedCount} failed queue job(s) detected.");
}
