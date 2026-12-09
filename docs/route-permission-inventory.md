# Route permission inventory

Generated from actual route declarations. This is a role-gate inventory, not proof of ownership or active-account enforcement. Every controller/model path still requires method-level review. Router::requireRole checks session identity/role; it does not itself revalidate active status. Denials: 401 absent session, 403 wrong role; controller-specific ownership and sanctions may add denials. No permissions changed.

| Method | API | Declared roles | Controller method | Source line | Ownership/area/status review |
| --- | --- | --- | --- | --- | --- |
| POST | `/auth/register` | public/session-specific | `AuthController::register` | 30 | Pending method-level evidence; do not infer from role gate |
| POST | `/auth/register/renting-party` | public/session-specific | `AuthController::registerRentingParty` | 104 | Pending method-level evidence; do not infer from role gate |
| POST | `/auth/register/freelance-worker` | public/session-specific | `AuthController::registerFreelanceWorker` | 200 | Pending method-level evidence; do not infer from role gate |
| POST | `/auth/login` | public/session-specific | `AuthController::login` | 280 | Pending method-level evidence; do not infer from role gate |
| POST | `/auth/logout` | public/session-specific | `AuthController::logout` | 342 | Pending method-level evidence; do not infer from role gate |
| GET | `/auth/me` | public/session-specific | `AuthController::me` | 349 | Pending method-level evidence; do not infer from role gate |
| GET | `/notifications` | customer,renting_party,freelance_worker,delivery_personnel,maintenance_tech,area_manager,admin | `NotificationController::index` | 8 | Pending method-level evidence; do not infer from role gate |
| GET | `/notifications/unread-count` | customer,renting_party,freelance_worker,delivery_personnel,maintenance_tech,area_manager,admin | `NotificationController::unreadCount` | 37 | Pending method-level evidence; do not infer from role gate |
| GET | `/area-manager/deliveries` | area_manager | `DeliveryController::index` | 8 | Pending method-level evidence; do not infer from role gate |
| GET | `/area-manager/deliveries/{id}/available-personnel` | area_manager | `DeliveryController::availablePersonnel` | 17 | Pending method-level evidence; do not infer from role gate |
| GET | `/area-manager/deliveries/{id}/available-vehicles` | area_manager | `DeliveryController::availableVehicles` | 36 | Pending method-level evidence; do not infer from role gate |
| POST | `/area-manager/deliveries/{id}/status` | area_manager | `DeliveryController::status` | 43 | Pending method-level evidence; do not infer from role gate |
| POST | `/area-manager/deliveries/{id}/assign` | area_manager | `DeliveryController::assign` | 25 | Pending method-level evidence; do not infer from role gate |
| POST | `/area-manager/deliveries/{id}/cancel` | area_manager | `DeliveryController::cancel` | 50 | Pending method-level evidence; do not infer from role gate |
| POST | `/notifications/read` | customer,renting_party,freelance_worker,delivery_personnel,maintenance_tech,area_manager,admin | `NotificationController::markRead` | 15 | Pending method-level evidence; do not infer from role gate |
| GET | `/admin/areas` | admin | `AreaController::index` | 9 | Pending method-level evidence; do not infer from role gate |
| POST | `/admin/areas` | admin | `AreaController::store` | 16 | Pending method-level evidence; do not infer from role gate |
| PUT | `/admin/areas/{id}` | admin | `AreaController::update` | 26 | Pending method-level evidence; do not infer from role gate |
| POST | `/admin/areas/{id}/activate` | admin | `AreaController::activate` | 37 | Pending method-level evidence; do not infer from role gate |
| POST | `/admin/areas/{id}/deactivate` | admin | `AreaController::deactivate` | 38 | Pending method-level evidence; do not infer from role gate |
| GET | `/admin/area-managers` | admin | `AreaManagerController::index` | 34 | Pending method-level evidence; do not infer from role gate |
| PUT | `/admin/area-managers/{id}/area` | admin | `AreaManagerController::assignArea` | 99 | Pending method-level evidence; do not infer from role gate |
| POST | `/admin/area-managers` | admin | `AreaManagerController::store` | 42 | Pending method-level evidence; do not infer from role gate |
| GET | `/catalogue` | public/session-specific | `CatalogueController::index` | 24 | Pending method-level evidence; do not infer from role gate |
| GET | `/catalogue/types/{id}/fields` | public/session-specific | `CatalogueController::fields` | 30 | Pending method-level evidence; do not infer from role gate |
| GET | `/admin/catalogue` | admin | `AdminCatalogueController::index` | 36 | Pending method-level evidence; do not infer from role gate |
| POST | `/admin/catalogue/categories` | admin | `AdminCatalogueController::storeCategory` | 52 | Pending method-level evidence; do not infer from role gate |
| PUT | `/admin/catalogue/categories/{id}` | admin | `AdminCatalogueController::updateCategory` | 60 | Pending method-level evidence; do not infer from role gate |
| POST | `/admin/catalogue/categories/{id}/deactivate` | admin | `AdminCatalogueController::deactivateCategory` | 80 | Pending method-level evidence; do not infer from role gate |
| POST | `/admin/catalogue/categories/{id}/activate` | admin | `AdminCatalogueController::activateCategory` | 88 | Pending method-level evidence; do not infer from role gate |
| POST | `/admin/catalogue/types` | admin | `AdminCatalogueController::storeType` | 102 | Pending method-level evidence; do not infer from role gate |
| GET | `/admin/catalogue/types/{id}` | admin | `AdminCatalogueController::showType` | 96 | Pending method-level evidence; do not infer from role gate |
| PUT | `/admin/catalogue/types/{id}` | admin | `AdminCatalogueController::updateType` | 117 | Pending method-level evidence; do not infer from role gate |
| POST | `/admin/catalogue/types/{id}/deactivate` | admin | `AdminCatalogueController::deactivateType` | 130 | Pending method-level evidence; do not infer from role gate |
| POST | `/admin/catalogue/types/{id}/activate` | admin | `AdminCatalogueController::activateType` | 141 | Pending method-level evidence; do not infer from role gate |
| GET | `/equipment` | public/session-specific | `EquipmentBrowseController::index` | 39 | Pending method-level evidence; do not infer from role gate |
| GET | `/equipment/{id}` | public/session-specific | `EquipmentBrowseController::show` | 82 | Pending method-level evidence; do not infer from role gate |
| GET | `/equipment/{id}/photos/{photoId}` | public/session-specific | `EquipmentBrowseController::photo` | 123 | Pending method-level evidence; do not infer from role gate |
| GET | `/renting-party/equipment` | renting_party | `RentingPartyEquipmentController::index` | 62 | Pending method-level evidence; do not infer from role gate |
| POST | `/renting-party/equipment` | renting_party | `RentingPartyEquipmentController::store` | 90 | Pending method-level evidence; do not infer from role gate |
| GET | `/renting-party/equipment/{id}` | renting_party | `RentingPartyEquipmentController::show` | 84 | Pending method-level evidence; do not infer from role gate |
| PUT | `/renting-party/equipment/{id}` | renting_party | `RentingPartyEquipmentController::update` | 100 | Pending method-level evidence; do not infer from role gate |
| DELETE | `/renting-party/equipment/{id}` | renting_party | `RentingPartyEquipmentController::destroy` | 136 | Pending method-level evidence; do not infer from role gate |
| POST | `/renting-party/equipment/{id}/status` | renting_party | `RentingPartyEquipmentController::updateStatus` | 114 | Pending method-level evidence; do not infer from role gate |
| POST | `/renting-party/equipment/{id}/photos` | renting_party | `RentingPartyEquipmentController::storePhoto` | 170 | Pending method-level evidence; do not infer from role gate |
| POST | `/renting-party/equipment/{id}/photos/{photoId}/cover` | renting_party | `RentingPartyEquipmentController::coverPhoto` | 198 | Pending method-level evidence; do not infer from role gate |
| DELETE | `/renting-party/equipment/{id}/photos/{photoId}` | renting_party | `RentingPartyEquipmentController::destroyPhoto` | 208 | Pending method-level evidence; do not infer from role gate |
| GET | `/renting-party/type-requests` | renting_party | `EquipmentTypeRequestController::mine` | 29 | Pending method-level evidence; do not infer from role gate |
| POST | `/renting-party/type-requests` | renting_party | `EquipmentTypeRequestController::store` | 38 | Pending method-level evidence; do not infer from role gate |
| GET | `/admin/type-requests` | admin | `EquipmentTypeRequestController::index` | 73 | Pending method-level evidence; do not infer from role gate |
| POST | `/admin/type-requests/{id}/approve` | admin | `EquipmentTypeRequestController::approve` | 92 | Pending method-level evidence; do not infer from role gate |
| POST | `/admin/type-requests/{id}/reject` | admin | `EquipmentTypeRequestController::reject` | 108 | Pending method-level evidence; do not infer from role gate |
| GET | `/area-manager/area` | area_manager | `AreaManagerController::areaContext` | 28 | Pending method-level evidence; do not infer from role gate |
| GET | `/area-manager/delivery-personnel/{id}` | area_manager | `DeliveryPersonnelController::show` | 30 | Pending method-level evidence; do not infer from role gate |
| GET | `/area-manager/technicians/{id}` | area_manager | `MaintenanceTechController::show` | 28 | Pending method-level evidence; do not infer from role gate |
| GET | `/area-manager/delivery-personnel` | area_manager | `DeliveryPersonnelController::index` | 24 | Pending method-level evidence; do not infer from role gate |
| POST | `/area-manager/delivery-personnel` | area_manager | `DeliveryPersonnelController::store` | 44 | Pending method-level evidence; do not infer from role gate |
| GET | `/area-manager/technicians` | area_manager | `MaintenanceTechController::index` | 22 | Pending method-level evidence; do not infer from role gate |
| POST | `/area-manager/technicians` | area_manager | `MaintenanceTechController::store` | 42 | Pending method-level evidence; do not infer from role gate |
| GET | `/area-manager/vehicles` | area_manager | `VehicleController::index` | 39 | Pending method-level evidence; do not infer from role gate |
| POST | `/area-manager/vehicles` | area_manager | `VehicleController::store` | 55 | Pending method-level evidence; do not infer from role gate |
| GET | `/area-manager/vehicles/{id}` | area_manager | `VehicleController::show` | 49 | Pending method-level evidence; do not infer from role gate |
| PUT | `/area-manager/vehicles/{id}` | area_manager | `VehicleController::update` | 77 | Pending method-level evidence; do not infer from role gate |
| DELETE | `/area-manager/vehicles/{id}` | area_manager | `VehicleController::destroy` | 111 | Pending method-level evidence; do not infer from role gate |
| POST | `/area-manager/vehicles/{id}/restore` | area_manager | `VehicleController::restore` | 133 | Pending method-level evidence; do not infer from role gate |
| GET | `/freelancer/profile` | freelance_worker | `FreelanceWorkerController::showProfile` | 57 | Pending method-level evidence; do not infer from role gate |
| PUT | `/freelancer/profile` | freelance_worker | `FreelanceWorkerController::updateProfile` | 73 | Pending method-level evidence; do not infer from role gate |
| PUT | `/freelancer/availability` | freelance_worker | `FreelanceWorkerController::updateAvailability` | 152 | Pending method-level evidence; do not infer from role gate |
| GET | `/freelancer/documents` | freelance_worker | `FreelanceWorkerController::indexDocuments` | 170 | Pending method-level evidence; do not infer from role gate |
| POST | `/freelancer/documents` | freelance_worker | `FreelanceWorkerController::storeDocument` | 194 | Pending method-level evidence; do not infer from role gate |
| GET | `/freelancer/portfolio` | freelance_worker | `FreelanceWorkerController::indexPortfolio` | 231 | Pending method-level evidence; do not infer from role gate |
| POST | `/freelancer/portfolio` | freelance_worker | `FreelanceWorkerController::storePortfolio` | 255 | Pending method-level evidence; do not infer from role gate |
| GET | `/freelancer/portfolio/{id}/image` | freelance_worker | `FreelanceWorkerController::showPortfolioImage` | 328 | Pending method-level evidence; do not infer from role gate |
| GET | `/freelancer/payout-providers` | freelance_worker | `PayoutMethodController::indexProviders` | 92 | Pending method-level evidence; do not infer from role gate |
| GET | `/freelancer/payout-methods` | freelance_worker | `PayoutMethodController::index` | 119 | Pending method-level evidence; do not infer from role gate |
| POST | `/freelancer/payout-methods` | freelance_worker | `PayoutMethodController::store` | 139 | Pending method-level evidence; do not infer from role gate |
| POST | `/freelancer/payout-methods/{id}/default` | freelance_worker | `PayoutMethodController::makeDefault` | 222 | Pending method-level evidence; do not infer from role gate |
| DELETE | `/freelancer/payout-methods/{id}` | freelance_worker | `PayoutMethodController::destroy` | 240 | Pending method-level evidence; do not infer from role gate |
| GET | `/customer/jobs` | customer | `JobController::index` | 35 | Pending method-level evidence; do not infer from role gate |
| POST | `/customer/jobs` | customer | `JobController::store` | 59 | Pending method-level evidence; do not infer from role gate |
| GET | `/customer/jobs/{id}` | customer | `JobController::show` | 46 | Pending method-level evidence; do not infer from role gate |
| PUT | `/customer/jobs/{id}` | customer | `JobController::update` | 73 | Pending method-level evidence; do not infer from role gate |
| DELETE | `/customer/jobs/{id}` | customer | `JobController::destroy` | 96 | Pending method-level evidence; do not infer from role gate |
| POST | `/customer/jobs/{id}/publish` | customer | `JobController::publish` | 115 | Pending method-level evidence; do not infer from role gate |
| GET | `/customer/jobs/{id}/bids` | customer | `JobController::bids` | 139 | Pending method-level evidence; do not infer from role gate |
| POST | `/customer/jobs/{id}/hire` | customer | `JobController::hire` | 148 | Pending method-level evidence; do not infer from role gate |
| POST | `/customer/jobs/{id}/complete` | customer | `JobController::complete` | 174 | Pending method-level evidence; do not infer from role gate |
| GET | `/freelancer/job-offers` | freelance_worker | `JobOfferController::jobOffers` | 47 | Pending method-level evidence; do not infer from role gate |
| POST | `/freelancer/job-offers/{id}/decline` | freelance_worker | `JobOfferController::declineOffer` | 78 | Pending method-level evidence; do not infer from role gate |
| POST | `/freelancer/bids` | freelance_worker | `JobOfferController::placeBid` | 108 | Pending method-level evidence; do not infer from role gate |
| GET | `/freelancer/dashboard` | freelance_worker | `FreelanceWorkerMockController::dashboard` | 64 | Pending method-level evidence; do not infer from role gate |
| GET | `/freelancer/jobs` | freelance_worker | `FreelanceWorkerMockController::jobs` | 87 | Pending method-level evidence; do not infer from role gate |
| POST | `/freelancer/jobs/{id}/rating` | freelance_worker | `FreelanceWorkerMockController::rateCustomer` | 98 | Pending method-level evidence; do not infer from role gate |
| GET | `/freelancer/payments` | freelance_worker | `FreelanceWorkerMockController::payments` | 108 | Pending method-level evidence; do not infer from role gate |
| GET | `/freelancer/invoices/{id}` | freelance_worker | `FreelanceWorkerMockController::invoice` | 116 | Pending method-level evidence; do not infer from role gate |
| GET | `/freelancer/conversations` | freelance_worker | `MessageController::conversations` | 34 | Pending method-level evidence; do not infer from role gate |
| GET | `/freelancer/messages` | freelance_worker | `MessageController::messages` | 42 | Pending method-level evidence; do not infer from role gate |
| POST | `/freelancer/messages` | freelance_worker | `MessageController::sendMessage` | 58 | Pending method-level evidence; do not infer from role gate |
| GET | `/freelancer/notifications` | freelance_worker | `NotificationController::index` | 8 | Pending method-level evidence; do not infer from role gate |
| POST | `/freelancer/notifications/read` | freelance_worker | `NotificationController::markRead` | 15 | Pending method-level evidence; do not infer from role gate |
| GET | `/freelancer/complaints` | freelance_worker | `ComplaintController::index` | 30 | Pending method-level evidence; do not infer from role gate |
| POST | `/freelancer/complaints` | freelance_worker | `ComplaintController::store` | 44 | Pending method-level evidence; do not infer from role gate |
| GET | `/complaints/metadata` | public/session-specific | `ComplaintController::metadata` | 12 | Pending method-level evidence; do not infer from role gate |
| GET | `/complaints/targets` | public/session-specific | `ComplaintController::targets` | 23 | Pending method-level evidence; do not infer from role gate |
| GET | `/complaints` | public/session-specific | `ComplaintController::index` | 30 | Pending method-level evidence; do not infer from role gate |
| POST | `/complaints` | public/session-specific | `ComplaintController::store` | 44 | Pending method-level evidence; do not infer from role gate |
| GET | `/complaints/{id}` | public/session-specific | `ComplaintController::show` | 84 | Pending method-level evidence; do not infer from role gate |
| GET | `/complaints/{id}/attachment` | public/session-specific | `ComplaintController::attachment` | 189 | Pending method-level evidence; do not infer from role gate |
| POST | `/complaints/{id}/status` | admin | `ComplaintController::updateStatus` | 89 | Pending method-level evidence; do not infer from role gate |
| POST | `/complaints/{id}/suspend-target` | admin | `ComplaintController::suspendTarget` | 122 | Pending method-level evidence; do not infer from role gate |
| POST | `/complaints/{id}/ban-target` | admin | `ComplaintController::banTarget` | 123 | Pending method-level evidence; do not infer from role gate |
| GET | `/complaints/{id}/sanctions` | admin | `ComplaintController::sanctionHistory` | 139 | Pending method-level evidence; do not infer from role gate |
| POST | `/complaints/{id}/resolve` | admin | `ComplaintController::resolve` | 108 | Pending method-level evidence; do not infer from role gate |
| POST | `/complaints/{id}/dismiss` | admin | `ComplaintController::dismiss` | 109 | Pending method-level evidence; do not infer from role gate |
| POST | `/complaints/{id}/escalate` | admin | `ComplaintController::escalate` | 110 | Pending method-level evidence; do not infer from role gate |
| GET | `/complaints/{id}/history` | public/session-specific | `ComplaintController::history` | 112 | Pending method-level evidence; do not infer from role gate |
| POST | `/complaints/{id}/classification` | admin | `ComplaintController::classify` | 148 | Pending method-level evidence; do not infer from role gate |
| GET | `/customer/conversations` | customer | `MessageController::conversations` | 34 | Pending method-level evidence; do not infer from role gate |
| GET | `/customer/messages` | customer | `MessageController::messages` | 42 | Pending method-level evidence; do not infer from role gate |
| POST | `/customer/messages` | customer | `MessageController::sendMessage` | 58 | Pending method-level evidence; do not infer from role gate |
| GET | `/renting-party/conversations` | renting_party | `MessageController::conversations` | 34 | Pending method-level evidence; do not infer from role gate |
| GET | `/renting-party/messages` | renting_party | `MessageController::messages` | 42 | Pending method-level evidence; do not infer from role gate |
| POST | `/renting-party/messages` | renting_party | `MessageController::sendMessage` | 58 | Pending method-level evidence; do not infer from role gate |
| GET | `/delivery-personnel/conversations` | delivery_personnel | `MessageController::conversations` | 34 | Pending method-level evidence; do not infer from role gate |
| GET | `/delivery-personnel/messages` | delivery_personnel | `MessageController::messages` | 42 | Pending method-level evidence; do not infer from role gate |
| POST | `/delivery-personnel/messages` | delivery_personnel | `MessageController::sendMessage` | 58 | Pending method-level evidence; do not infer from role gate |
| GET | `/technician/conversations` | maintenance_tech | `MessageController::conversations` | 34 | Pending method-level evidence; do not infer from role gate |
| GET | `/technician/messages` | maintenance_tech | `MessageController::messages` | 42 | Pending method-level evidence; do not infer from role gate |
| POST | `/technician/messages` | maintenance_tech | `MessageController::sendMessage` | 58 | Pending method-level evidence; do not infer from role gate |
| GET | `/customer/message-users` | customer | `MessageController::users` | 9 | Pending method-level evidence; do not infer from role gate |
| POST | `/customer/conversations` | customer | `MessageController::startConversation` | 19 | Pending method-level evidence; do not infer from role gate |
| GET | `/renting-party/message-users` | renting_party | `MessageController::users` | 9 | Pending method-level evidence; do not infer from role gate |
| POST | `/renting-party/conversations` | renting_party | `MessageController::startConversation` | 19 | Pending method-level evidence; do not infer from role gate |
| GET | `/freelancer/message-users` | freelance_worker | `MessageController::users` | 9 | Pending method-level evidence; do not infer from role gate |
| POST | `/freelancer/conversations` | freelance_worker | `MessageController::startConversation` | 19 | Pending method-level evidence; do not infer from role gate |
| GET | `/delivery-personnel/message-users` | delivery_personnel | `MessageController::users` | 9 | Pending method-level evidence; do not infer from role gate |
| POST | `/delivery-personnel/conversations` | delivery_personnel | `MessageController::startConversation` | 19 | Pending method-level evidence; do not infer from role gate |
| GET | `/technician/message-users` | maintenance_tech | `MessageController::users` | 9 | Pending method-level evidence; do not infer from role gate |
| POST | `/technician/conversations` | maintenance_tech | `MessageController::startConversation` | 19 | Pending method-level evidence; do not infer from role gate |
| GET | `/admin/users` | admin | `AdminUserController::index` | 11 | Pending method-level evidence; do not infer from role gate |
| POST | `/admin/users/{id}/suspend` | admin | `AdminUserController::suspend` | 15 | Pending method-level evidence; do not infer from role gate |
| POST | `/admin/users/{id}/ban` | admin | `AdminUserController::ban` | 16 | Pending method-level evidence; do not infer from role gate |
| GET | `/admin/users/{id}/sanctions` | admin | `AdminUserController::history` | 17 | Pending method-level evidence; do not infer from role gate |
| GET | `/profile` | customer,renting_party,maintenance_tech,delivery_personnel,area_manager,admin | `ProfileController::show` | 49 | Pending method-level evidence; do not infer from role gate |
| PUT | `/profile` | customer,renting_party,maintenance_tech,delivery_personnel,area_manager,admin | `ProfileController::update` | 56 | Pending method-level evidence; do not infer from role gate |
| GET | `/profile/photo` | public/session-specific | `ProfileController::showPhoto` | 219 | Pending method-level evidence; do not infer from role gate |
| POST | `/profile/photo` | public/session-specific | `ProfileController::uploadPhoto` | 179 | Pending method-level evidence; do not infer from role gate |
| DELETE | `/profile/photo` | public/session-specific | `ProfileController::deletePhoto` | 205 | Pending method-level evidence; do not infer from role gate |
| GET | `/admin/documents` | admin | `AdminDocumentController::index` | 31 | Pending method-level evidence; do not infer from role gate |
| GET | `/admin/documents/{id}/file` | admin | `AdminDocumentController::file` | 52 | Pending method-level evidence; do not infer from role gate |
| POST | `/admin/documents/{id}/verify` | admin | `AdminDocumentController::verify` | 85 | Pending method-level evidence; do not infer from role gate |
| POST | `/admin/documents/{id}/reject` | admin | `AdminDocumentController::reject` | 93 | Pending method-level evidence; do not infer from role gate |
| GET | `/customer/wishlist` | customer | `WishlistController::index` | 16 | Pending method-level evidence; do not infer from role gate |
| POST | `/customer/wishlist` | customer | `WishlistController::store` | 27 | Pending method-level evidence; do not infer from role gate |
| DELETE | `/customer/wishlist/{equipment_id}` | customer | `WishlistController::destroy` | 32 | Pending method-level evidence; do not infer from role gate |

## Week 7 reviewed additions — 7 December 2026

Router currently revalidates active account/role for protected routes (the earlier introductory description is historical). The existing profile read permission now includes two protected same-area photo adapters; driver writes and per-user preference scope were explicitly approved by the user. No technician write or extra messaging permission was added.

| Method | API | Roles | Controller / record scope |
| --- | --- | --- | --- |
| GET | `/area-manager/delivery-personnel/{id}/photo` | area_manager | DeliveryPersonnelController::photo; current active assigned area, exact role/subtype |
| GET | `/area-manager/technicians/{id}/photo` | area_manager | MaintenanceTechController::photo; same scope for technician |
| PUT | `/area-manager/delivery-personnel/{id}/availability` | area_manager | DeliveryPersonnelController::availability; active same-area driver, available/unavailable only, no holds/busy override |
| GET | `/notification-preferences` | existing seven notification roles | NotificationController::preferences; session user only |
| PUT | `/notification-preferences` | existing seven notification roles | NotificationController::updatePreferences; session user, only message/in_app/boolean, expected version |

Actual authorization/invalid-ID/foreign-area/sensitive-field/role-change tests are in week7_http_test.php and week7_model_test.php. Browser and process tests cover session cleanup and concurrent mutations. This is evidence for those reviewed paths, not certification of all historical routes. See the Week 7 review for counts and external blockers.
