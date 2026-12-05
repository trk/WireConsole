# Aegean Voyages Real-World Example Pack (WireConsole)

Operational telemetry and audit-log inspection snippets for **Aegean Voyages** (`aegeanvoyages.example`) using `ProcessWireConsole` and `Totoglu\WireConsole\ConsoleRuntime`.

## Files

- `console-runtime-telemetry.php`: Reads RBAC-safe overview telemetry, migration counts, queue depth, backup list, and scheduled task status via `ConsoleRuntime`.
- `custom-console-audit-check.php`: Queries the `wire-console-audit` log channel and inspects maintenance mode status for deployment health checks.
