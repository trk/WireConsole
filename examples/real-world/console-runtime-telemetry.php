<?php

declare(strict_types=1);

namespace ProcessWire;

use Totoglu\WireConsole\ConsoleRuntime;

/**
 * Aegean Voyages (aegeanvoyages.example)
 * Collect live operational telemetry from ConsoleRuntime for an admin status card.
 */
$runtime = ConsoleRuntime::make($wire);

$summary = [
	'consolePackageReady' => $runtime->isConsolePackageAvailable(),
	'boostPackageReady' => $runtime->isBoostPackageAvailable(),
	'maintenance' => $runtime->getMaintenanceStatus(),
	'queues' => $runtime->getQueuesSummary(),
	'overview' => $runtime->getOverviewTelemetry(),
];

echo json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
