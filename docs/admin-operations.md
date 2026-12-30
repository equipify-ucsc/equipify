# Admin and Area Manager operations

This branch uses the numbered 035 deliveries and delivery_actions tables. The
Week 6 teammate branch uses different delivery statuses, a separate status log
and rental handover services. Do not overlay those tables or import the demo
dump into an existing installation.

## Setup

Use a disposable database first. Apply the numbered schema in filename order
after creating the database separately. On an existing installation check
for 059 before adding it. It uses the district mapping from teammate commit
1453497. Existing operational areas remain independent of profile districts.

Apply missing extensions once. The operations test uses the Week 4 personnel
assignment migration, Week 5 notification events and week6_operations.sql.
Keep the existing Week 5 workflow, classification and sanctions migrations
for full admin review functionality. DDL can partially commit. Back up and
check the current columns and constraints before upgrading an existing database.
No existing record is automatically assigned a district, complaint area or
return rental. Fresh reviews tables retain the self-review restriction and
restrict changes to referenced user IDs for MariaDB compatibility.

## Workflow and limits

* Admin → Area Managers → Districts maps one district to one area. Remove an
  old mapping before moving a district. Inactive areas retain their mappings
  but deny manager access. Existing delivery records retain their original area.
* Admin complaint details can share a summary with one area or revoke it.
  Managers see the subject, category, ID, date and status. Review the subject
  for sensitive details before sharing. Attachments, descriptions, identities
  and sanctions remain outside this view.
* Maintenance uses the listing district and requires the requester to own the
  listing. Assignment checks active account, technician area, category,
  availability and request version. An in-app notification commits with the
  assignment. Mail uses the existing server transport after commit. Set
  EQUIPIFY_MAIL_FROM and configure the transport. File transport writes a
  local message and does not establish inbox delivery.
* Return assignments consume persisted active or overdue platform_return
  rentals with an existing delivery address and mapped pickup district. The
  destination is the equipment address. Dispatch creates one pending delivery
  per rental. Reserve personnel and vehicle on the delivery board. Failed or
  cancelled returns retain the unique link. A second attempt needs a separate
  retry policy. This does not change rental settlement, handover codes or
  customer and renting-party submission flows.
* Reporting failure from in_transit releases reservations, records history
  and alerts the driver and active managers in the delivery area. Manager
  alert visibility follows current area membership.
* Late alerts remain opt-in. With an explicitly selected EQUIPIFY_DB_NAME,
  EQUIPIFY_DELIVERY_DEADLINE_SOURCE=scheduled_end_at and
  EQUIPIFY_DELIVERY_MANAGER_SOURCE=assigned_by, a scheduler can invoke
  `php backend/tools/run_delivery_alerts.php` once per minute. Use the same
  policy settings on the API. The default grace is 30 minutes. No scheduler
  is installed by the migration.

## Repeat the integration checks

Use a disposable local MariaDB instance on port 13307 with its data directory
under tmp. Set EQUIPIFY_DB_PORT=13307. Run `php backend/tests/operations_test.php`
from the repository root. Set EQUIPIFY_DB_NAME to the test database printed
by that command in both shells. Serve it with
`php -S 127.0.0.1:18090 backend/tests/isolated_router.php`. In the other shell
run `node backend/tests/operations_frontend_test.js` with Playwright installed.
Set CHROMIUM_PATH if using a system Chromium. Each browser run needs a fresh
fixture because the test assigns requests, dispatches a return, changes
coverage and revokes complaint sharing.
