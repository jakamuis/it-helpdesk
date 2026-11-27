# n8n development deployment

Prepared on Ubuntu `glpisvr` (192.168.1.189), 27 November 2026 WIB.
Runtime: `/home/glpiusr/n8n-dev`, separate Compose project `it-helpdesk-n8n`.
Existing GLPI, WAHA, wa-glpi and AI services are retained. No production cutover performed.

## Deployment and access

Image pinned to 2.49.8, persistent named volume, timezone Asia/Jakarta.
The runtime `.env` holds a randomly generated encryption key with private permissions.
Do not replace or lose this key: back it up together with the n8n data volume.
Host networking is intentional: bridge-network GLPI authentication failed whereas host-network authentication succeeded with the same credentials. GLPI client access rules were not changed.
Editor and runner broker bind to loopback. Access through SSH tunnel:

    ssh -L 5678:127.0.0.1:5678 glpiusr@192.168.1.189

Then open http://localhost:5678 and complete owner setup. No owner account was invented.
Secure cookie is disabled only for this HTTP loopback/tunnel setup; enable it when configuring HTTPS access.
No host package, firewall, or Apache changes were made.

## Imported workflows (all inactive)

- `glpiReadOnlySmoke`: manual 20-ticket read, mapping, session cleanup.
- `glpiReadAllSmoke`: manual paginated read, 100 tickets per request, maximum 100 pages. Fails explicitly at the 10,000-item safety limit. Pagination completion uses the API Content-Range, not a guessed page counter.
- `glpiSheetsTestManual`: manual read of 20 tickets, session closed BEFORE spreadsheet write, upsert to GLPI_TICKETS_TEST by ticket_id. Does not write inventory tabs. Sheets version 3 configuration is imported but actual write behavior remains unverified because Google returned HTTP 403 on test-tab creation.

GLPI fetch and mapping errors attempt session cleanup and then fail execution. Session cleanup executes once per run. GLPI reads retry at most three times. Init-session and ambiguous Sheets writes are not blindly retried. Manual executions must be serialized; production concurrency is capped at one, but that cap does not serialize editor/CLI manual runs.

Credentials were imported directly on Ubuntu from existing server configuration into encrypted n8n storage. No credential values are included in Git. Temporary plaintext import file was removed.

Ticket timestamps retain the source API representation; synced_at is ISO UTC. Validate GLPI timezone and desired display format before production use. Status/priority labels must be reviewed against local GLPI customization.

## Test results and remaining gates

See test-results.json for actual results. Private CLI logs at the runtime directory may contain ticket/session data: do not commit or share them.
Google service account can read the configured inventory spreadsheet, but creating a test tab returned HTTP 403. Provide a dedicated writable test spreadsheet shared as Editor with the service account, update the workflow document ID, and prepare exact headers from the workflow output.

Before enabling production:
1. Verify append/update behavior by running twice and confirming no duplicate ticket IDs.
2. Verify updated ticket fields and new tickets using approved fixtures/test records.
3. Exercise partial failure/retry and overlap handling.
4. Extend Sheets workflow pagination using the separately tested read-only workflow and validate total counts.
5. Add and validate scheduler while inactive; review destination and field mapping.
6. Compare with GLPI/existing sync for 2–3 days using separate output tabs.
7. Identify the exact old scheduler before switching. No old GLPI-to-Sheets cron entry was found in the current user's crontab or the inspected system timer list; other users/services were not exhaustively audited.

SLA automation is a subsequent stage: first inspect existing status/request notifications, use GLPI SLA calendars/deadlines, design persistent reminder deduplication, run simulation, then test only with an approved recipient. No SLA sends are configured here.

## Backups and rollback

Git source checkpoint before deployment: 557df49 on feature/layanan-ti-cloud.
Private server backup: /home/glpiusr/backups/pre-n8n-20261127-161413/.
Contains middleware top-level files (including .env), mappings and SQLite online backup. SQLite integrity_check returned ok. This is NOT a full GLPI database, document storage or WAHA session backup.

To disable only the new service:

    cd /home/glpiusr/n8n-dev
    docker compose stop

Do not use down -v: it would delete n8n persistence. Existing services need no restoration for this additive deployment.
Before future cutover, back up affected spreadsheet data and acquire full backups appropriate to any GLPI/WAHA changes. Disable and drain the previous writer before enabling a new writer. To roll back a later sync cutover: disable/drain n8n, reconcile partial spreadsheet writes, then re-enable the recorded old scheduler.

For n8n backup: stop only n8n, archive its named data volume with restrictive permissions, back up runtime .env separately in private storage, then restart. Restore both matching volume and key, and test health plus credential decryption. This restore test has not yet been performed.
