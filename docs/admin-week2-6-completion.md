# Equipify Admin and Area Manager verification

Work started at `52396fe` on `feature/admin-week2-6-completion`. **Partial completion.** The flows below passed within this branch's schema. The original 10-week plan was absent from the checkout, available Git history and supplied workspace files. The week mapping uses the repository's week documents, work audit and test names. Exact plan acceptance remains open.

## Demo and Windows setup

Run from the checkout root in Windows PowerShell with XAMPP PHP 8.1+ and MariaDB installed. Use an isolated local checkout outside a public web root. PHP needs PDO MySQL, mbstring and fileinfo. Adjust the XAMPP path if necessary.

```powershell
powershell.exe -NoProfile -File .\Test-Admin.ps1 -XamppRoot C:\xampp
```

Add `-TestOnly` for fixture, file-mail and operations checks without a web server. The script checks both ports, creates a unique directory in tmp, initializes MariaDB using the bundled installer or factory backup, verifies the server directory and creates a fresh database. It never starts the usual XAMPP services. Ctrl+C ends the demo. The script requests shutdown of its own verified instance and retains the temporary files. Windows startup and shutdown still need a native run. PowerShell 7 parsed the script successfully on Linux.

| Role | Local sign-in page | Synthetic email |
| --- | --- | --- |
| Admin | http://127.0.0.1:18090/frontend/Admin/Login/index.html | admin@week4.test |
| Area Manager | http://127.0.0.1:18090/frontend/Area%20Manager/Login/index.html | area_manager@week4.test |

Both use `Week4-Test-Only!42`. These are disposable local accounts. Both login forms and dashboard requests passed in Chromium. The Cloud demo is bound to loopback for the lifetime of its processes. Regenerate the demo for a fresh two-hour start window.

1. As manager, open Maintenance Assignments and assign Check motor. Open Complaints to see the shared subject without private details.
2. Open Delivery Assignments. Start the reserved trip on the active board and report failure. Check the failed history and Notifications. Return assignments includes an overdue rental ready for dispatch.
3. As Admin, open Area Managers and add Galle under Districts. Leave Colombo mapped for the maintenance and pickup examples. In Complaints & Users, open Test issue and change summary access to Admin only.

## Evidence by week

Counts are assertions from individual suites. Some suites include earlier tests, so counts should not be added together.

| Week | Verified on disposable data | Limits |
| --- | --- | --- |
| 2 | Admin and manager login, area creation and management, staff and vehicle access boundaries. Area HTTP suite passed 284 assertions. Admin account and complaint security passed 699. | No separate Week 2 specification was found. |
| 3 | 129 backend and 88 HTTP checks. The profile and document suite passed 540 HTTP/SQL checks, 8 concurrency checks and 68 browser checks. Offline email passed 55 formatting and 8 fallback checks. | No external email or inbox delivery test. |
| 4 | 89 assignment backend, 162 HTTP, 41 vehicle backend, 116 vehicle HTTP and 14 concurrency checks passed. Browser suites passed 47 delivery and 46 area/navigation checks. The combined test verified district mapping, technician eligibility, assignment, stale writes, file email and cross-area denial. | Synthetic logistics and persisted maintenance requests. No payment callback. |
| 5 | 74 complaint, 120 workflow, 415 sanction, 198 notification and 66 review security checks passed. HTTP suites passed 137 complaint, 98 workflow, 113 sanction, 514 area-access and 86 notification checks. Browser suites passed 35 classification, 24 workflow, 29 sanction, 36 area-access and 26 bell checks. Additional notification integration passed 370 API and 83 browser checks. | Managers see routed summaries only. Admin retains full complaint review. |
| 6 | 216 delivery model/API checks, 21 contract checks, 39 policy checks, 33 late-event checks and 30 browser checks passed. Duplicate/cancellation alert races passed. Chromium confirmed live polling, history, search, filters and session clearing. The migrated operations run verified dispatch, duplicate prevention, failure, manager and driver alerts, visibility after reassignment and two failed history records. | Late rules were exercised in isolation. Production scheduling remains off. |

## Integration and fixes

Reviewed remote heads main 0b09094, dev 952f538, admin-ui-updates eea1384 and Pasindu weeks 3 through 6 at 1453497, 9e66388, 0978a0f and d8db8ba. No branch merges. The district key in migration 059 agrees with the teammate schema. Existing inactive-area mappings remain reserved on this branch. New mappings now validate against the same district list as manager registration. Old spellings can still be removed.

The teammate 043 delivery table expects rental-linked trips, payment events, pickup status, handover codes and a separate status log. This branch uses 035 deliveries, delivery_actions, assignment versions and a unique return_rental_id. Overlaying the two manifests would create duplicate tables and incompatible lifecycle rules. Payment-triggered outbound creation remains blocked. The verified return path starts from stored active or overdue platform-return rentals. It does not settle rentals, verify handover codes or reopen a failed or cancelled trip. A shared trip model and retry policy are still needed before cross-branch acceptance.

MariaDB 11.8.9 on 127.0.0.1 port 13307 used a new directory below the ignored tmp folder. PHP 8.4.27 ran the isolated router. The combined fixture applied 51 numbered SQL files after separate database creation, notification events, personnel assignment, classification, workflow, sanctions, sanction compatibility and Week 6 operations. The pending extensions ran only on disposable databases. No existing application database was used. No live sendmail, SMTP or scheduled alert job ran.

MariaDB error 1020 occurred under real contention. Delivery and document writes now retry once after rollback of an owned transaction and recheck authorization and state. Adjacent reservations and competing decisions passed on rerun. Staff profiles now report unavailable activity when deliveries are absent. The profile layout also wraps long summary values at tablet widths.

Earlier runs hit incorrect fixture order, shared browser sessions, timeouts, obsolete test expectations and a duplicate extension attempt on a fixture already migrated by the Week 1 runner. The affected in-scope suites passed on isolated reruns. Stage 4 focused tests passed 157 HTTP and 47 browser checks with their intentionally unavailable notification handler. Notification acceptance uses the separate integrated tests. Browser checks were automated. The Windows Apache environment and an exhaustive whole-project suite were not tested.

## Outstanding actions

- Supply the original plan for an exact line-by-line comparison.
- Run the Windows command to confirm the local XAMPP distribution and startup behavior.
- Agree the shared rental and delivery model with the teammate before enabling payment-driven trips, handovers or repeat dispatch. Keep live mail and production scheduling disabled pending separate approval.
