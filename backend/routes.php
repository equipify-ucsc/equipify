<?php
/**
 * One line per endpoint: method, path, handler, allowed roles (omit = public).
 * Loaded by api/index.php with $router in scope.
 */

declare(strict_types=1);

// Stage 1 keeps the established database-backed route owners and role lists.
// Incoming routes are deliberately NOT registered until their integration gates pass:
// - Profiles/photos and Admin documents are approved additions below (Stage 3).
//   Freelancer account verification aggregation remains a separate policy blocker.
// - /auth/forgot-password and /auth/reset-password: atomic reset, trusted origin,
//   session revocation, abuse controls and reviewed mail delivery.
// - /deliveries, /profile-extras and /appointments: real ownership/persistence.
// - /conversations, /messages, /messaging/contacts, /notifications/counts and
//   PUT /notifications/read: adapters to existing real data, not fixture handlers.
// - /admin/users/{id}/status: no direct update/restore/deactivate bypass of sanctions.
// Do not enable these through a configuration flag. See docs/integration-admin-dev.md.

// Auth
$router->add('POST', '/auth/register', [AuthController::class, 'register']);
$router->add('POST', '/auth/register/renting-party', [AuthController::class, 'registerRentingParty']);
$router->add('POST', '/auth/register/freelance-worker', [AuthController::class, 'registerFreelanceWorker']);
$router->add('POST', '/auth/login',   [AuthController::class, 'login']);
$router->add('POST', '/auth/logout',   [AuthController::class, 'logout']);
$router->add('GET',  '/auth/me',       [AuthController::class, 'me']);

$notificationRoles = ['customer', 'renting_party', 'freelance_worker', 'delivery_personnel', 'maintenance_tech', 'area_manager', 'admin'];
$router->add('GET', '/notifications', [NotificationController::class, 'index'], $notificationRoles);
$router->add('GET', '/notifications/unread-count', [NotificationController::class, 'unreadCount'], $notificationRoles);
$router->add('GET', '/area-manager/complaints', [OperationsController::class, 'complaints'], ['area_manager']);
$router->add('GET', '/admin/complaints/{id}/area', [OperationsController::class, 'routing'], ['admin']);
$router->add('POST', '/admin/complaints/{id}/area', [OperationsController::class, 'routeComplaint'], ['admin']);
$router->add('POST', '/area-manager/returns/{id}/dispatch', [OperationsController::class, 'dispatch'], ['area_manager']);
$router->add('GET', '/area-manager/returns', [OperationsController::class, 'returns'], ['area_manager']);
$router->add('POST', '/area-manager/maintenance/{id}/assign', [OperationsController::class, 'assignTech'], ['area_manager']);
$router->add('GET', '/area-manager/maintenance', [OperationsController::class, 'maintenance'], ['area_manager']);
$router->add('POST', '/admin/areas/{id}/districts', [OperationsController::class, 'mapDistrict'], ['admin']);
$router->add('GET', '/admin/area-districts', [OperationsController::class, 'coverage'], ['admin']);
$router->add('GET', '/area-manager/deliveries', [DeliveryController::class, 'index'], ['area_manager']);
$router->add('GET', '/area-manager/deliveries/{id}/available-personnel', [DeliveryController::class, 'availablePersonnel'], ['area_manager']);
$router->add('GET', '/area-manager/deliveries/{id}/available-vehicles', [DeliveryController::class, 'availableVehicles'], ['area_manager']);
$router->add('POST', '/area-manager/deliveries/{id}/status', [DeliveryController::class, 'status'], ['area_manager']);
$router->add('POST', '/area-manager/deliveries/{id}/assign', [DeliveryController::class, 'assign'], ['area_manager']);
$router->add('POST', '/area-manager/deliveries/{id}/cancel', [DeliveryController::class, 'cancel'], ['area_manager']);
$router->add('POST', '/notifications/read', [NotificationController::class, 'markRead'], $notificationRoles);
$router->add('GET', '/notification-preferences', [NotificationController::class, 'preferences'], $notificationRoles);
$router->add('PUT', '/notification-preferences', [NotificationController::class, 'updatePreferences'], $notificationRoles);

// Admin: area manager registration (no public sign-up for this role)
$router->add('GET', '/admin/areas', [AreaController::class, 'index'], ['admin']);
$router->add('POST', '/admin/areas', [AreaController::class, 'store'], ['admin']);
$router->add('PUT', '/admin/areas/{id}', [AreaController::class, 'update'], ['admin']);
$router->add('POST', '/admin/areas/{id}/activate', [AreaController::class, 'activate'], ['admin']);
$router->add('POST', '/admin/areas/{id}/deactivate', [AreaController::class, 'deactivate'], ['admin']);
$router->add('GET',  '/admin/area-managers', [AreaManagerController::class, 'index'], ['admin']);
$router->add('PUT', '/admin/area-managers/{id}/area', [AreaManagerController::class, 'assignArea'], ['admin']);
$router->add('POST', '/admin/area-managers', [AreaManagerController::class, 'store'], ['admin']);

// Public: the equipment catalogue (categories -> types -> spec fields). Read
// only and needs no login, so logged-out visitors can browse and filter.
$router->add('GET', '/catalogue',                  [CatalogueController::class, 'index']);
$router->add('GET', '/catalogue/types/{id}/fields', [CatalogueController::class, 'fields']);

// Admin: manage the catalogue. Nothing is deleted, only deactivated, because
// listings point at their type and types at their category.
$router->add('GET',  '/admin/catalogue',                           [AdminCatalogueController::class, 'index'],              ['admin']);
$router->add('POST', '/admin/catalogue/categories',                [AdminCatalogueController::class, 'storeCategory'],      ['admin']);
$router->add('PUT',  '/admin/catalogue/categories/{id}',           [AdminCatalogueController::class, 'updateCategory'],     ['admin']);
$router->add('POST', '/admin/catalogue/categories/{id}/deactivate', [AdminCatalogueController::class, 'deactivateCategory'], ['admin']);
$router->add('POST', '/admin/catalogue/categories/{id}/activate',  [AdminCatalogueController::class, 'activateCategory'],   ['admin']);
$router->add('POST', '/admin/catalogue/types',                     [AdminCatalogueController::class, 'storeType'],          ['admin']);
$router->add('GET',  '/admin/catalogue/types/{id}',                [AdminCatalogueController::class, 'showType'],           ['admin']);
$router->add('PUT',  '/admin/catalogue/types/{id}',                [AdminCatalogueController::class, 'updateType'],         ['admin']);
$router->add('POST', '/admin/catalogue/types/{id}/deactivate',     [AdminCatalogueController::class, 'deactivateType'],     ['admin']);
$router->add('POST', '/admin/catalogue/types/{id}/activate',       [AdminCatalogueController::class, 'activateType'],       ['admin']);

// Public: browse listings (search + step-by-step filters), one listing, and
// listing photos (a hidden listing's photos are served to its owner only).
$router->add('GET', '/equipment',                          [EquipmentBrowseController::class, 'index']);
$router->add('GET', '/equipment/{id}',                     [EquipmentBrowseController::class, 'show']);
$router->add('GET', '/equipment/{id}/photos/{photoId}',    [EquipmentBrowseController::class, 'photo']);

// Renting party: own equipment listings. Removing a listing with rental
// history retires it instead of deleting it. Photos are uploaded one per
// request once the listing exists.
$router->add('GET',    '/renting-party/equipment',                               [RentingPartyEquipmentController::class, 'index'],        ['renting_party']);
$router->add('POST',   '/renting-party/equipment',                               [RentingPartyEquipmentController::class, 'store'],        ['renting_party']);
$router->add('GET',    '/renting-party/equipment/{id}',                          [RentingPartyEquipmentController::class, 'show'],         ['renting_party']);
$router->add('PUT',    '/renting-party/equipment/{id}',                          [RentingPartyEquipmentController::class, 'update'],       ['renting_party']);
$router->add('DELETE', '/renting-party/equipment/{id}',                          [RentingPartyEquipmentController::class, 'destroy'],      ['renting_party']);
$router->add('POST',   '/renting-party/equipment/{id}/status',                   [RentingPartyEquipmentController::class, 'updateStatus'], ['renting_party']);
$router->add('POST',   '/renting-party/equipment/{id}/photos',                   [RentingPartyEquipmentController::class, 'storePhoto'],   ['renting_party']);
$router->add('POST',   '/renting-party/equipment/{id}/photos/{photoId}/cover',   [RentingPartyEquipmentController::class, 'coverPhoto'],   ['renting_party']);
$router->add('DELETE', '/renting-party/equipment/{id}/photos/{photoId}',         [RentingPartyEquipmentController::class, 'destroyPhoto'], ['renting_party']);

// New equipment-type requests: a renting party asks, an admin approves (which
// creates the type) or rejects with a note.
$router->add('GET',  '/renting-party/type-requests',       [EquipmentTypeRequestController::class, 'mine'],    ['renting_party']);
$router->add('POST', '/renting-party/type-requests',       [EquipmentTypeRequestController::class, 'store'],   ['renting_party']);
$router->add('GET',  '/admin/type-requests',               [EquipmentTypeRequestController::class, 'index'],   ['admin']);
$router->add('POST', '/admin/type-requests/{id}/approve',  [EquipmentTypeRequestController::class, 'approve'], ['admin']);
$router->add('POST', '/admin/type-requests/{id}/reject',   [EquipmentTypeRequestController::class, 'reject'],  ['admin']);

// Area manager: staff registration (no public sign-up for either role)
$router->add('GET', '/area-manager/area', [AreaManagerController::class, 'areaContext'], ['area_manager']);
$router->add('GET', '/area-manager/delivery-personnel/{id}', [DeliveryPersonnelController::class, 'show'], ['area_manager']);
$router->add('GET', '/area-manager/technicians/{id}', [MaintenanceTechController::class, 'show'], ['area_manager']);
$router->add('GET', '/area-manager/delivery-personnel/{id}/photo', [DeliveryPersonnelController::class, 'photo'], ['area_manager']);
$router->add('PUT', '/area-manager/delivery-personnel/{id}/availability', [DeliveryPersonnelController::class, 'availability'], ['area_manager']);
$router->add('GET', '/area-manager/technicians/{id}/photo', [MaintenanceTechController::class, 'photo'], ['area_manager']);
$router->add('GET',  '/area-manager/delivery-personnel', [DeliveryPersonnelController::class, 'index'], ['area_manager']);
$router->add('POST', '/area-manager/delivery-personnel', [DeliveryPersonnelController::class, 'store'], ['area_manager']);
$router->add('GET',  '/area-manager/technicians',        [MaintenanceTechController::class, 'index'],   ['area_manager']);
$router->add('POST', '/area-manager/technicians',        [MaintenanceTechController::class, 'store'],   ['area_manager']);

// Area manager: delivery fleet. Removing a vehicle with delivery history
// retires it instead of deleting it; restore brings it back.
$router->add('GET',    '/area-manager/vehicles',              [VehicleController::class, 'index'],   ['area_manager']);
$router->add('POST',   '/area-manager/vehicles',              [VehicleController::class, 'store'],   ['area_manager']);
$router->add('GET',    '/area-manager/vehicles/{id}',         [VehicleController::class, 'show'],    ['area_manager']);
$router->add('PUT',    '/area-manager/vehicles/{id}',         [VehicleController::class, 'update'],  ['area_manager']);
$router->add('DELETE', '/area-manager/vehicles/{id}',         [VehicleController::class, 'destroy'], ['area_manager']);
$router->add('POST',   '/area-manager/vehicles/{id}/restore', [VehicleController::class, 'restore'], ['area_manager']);

// Freelance worker (equipment operator): own profile, credential documents and
// portfolio.
$router->add('GET',  '/freelancer/profile',      [FreelanceWorkerController::class, 'showProfile'],        ['freelance_worker']);
$router->add('PUT',  '/freelancer/profile',      [FreelanceWorkerController::class, 'updateProfile'],      ['freelance_worker']);
$router->add('PUT',  '/freelancer/availability', [FreelanceWorkerController::class, 'updateAvailability'], ['freelance_worker']);
$router->add('GET',  '/freelancer/documents',    [FreelanceWorkerController::class, 'indexDocuments'],     ['freelance_worker']);
$router->add('POST', '/freelancer/documents',    [FreelanceWorkerController::class, 'storeDocument'],      ['freelance_worker']);
$router->add('GET',  '/freelancer/portfolio',    [FreelanceWorkerController::class, 'indexPortfolio'],     ['freelance_worker']);
$router->add('POST', '/freelancer/portfolio',    [FreelanceWorkerController::class, 'storePortfolio'],     ['freelance_worker']);
$router->add('GET',  '/freelancer/portfolio/{id}/image', [FreelanceWorkerController::class, 'showPortfolioImage'], ['freelance_worker']);

// Freelance worker: payout destinations for PayHere. Account details are stored
// encrypted and are never read back, so there is no endpoint that returns one.
// The table is keyed on user_id, so delivery personnel can be added to these
// role lists when their payments page is built, with no other change.
$router->add('GET',    '/freelancer/payout-providers',        [PayoutMethodController::class, 'indexProviders'], ['freelance_worker']);
$router->add('GET',    '/freelancer/payout-methods',          [PayoutMethodController::class, 'index'],          ['freelance_worker']);
$router->add('POST',   '/freelancer/payout-methods',          [PayoutMethodController::class, 'store'],          ['freelance_worker']);
$router->add('POST',   '/freelancer/payout-methods/{id}/default', [PayoutMethodController::class, 'makeDefault'], ['freelance_worker']);
$router->add('DELETE', '/freelancer/payout-methods/{id}',     [PayoutMethodController::class, 'destroy'],        ['freelance_worker']);

// Customer: fixed-price job offers for freelance workers. Deleting an open job
// cancels it instead (see JobController::destroy); hiring picks one bid.
$router->add('GET',    '/customer/jobs',               [JobController::class, 'index'],    ['customer']);
$router->add('POST',   '/customer/jobs',               [JobController::class, 'store'],    ['customer']);
$router->add('GET',    '/customer/jobs/{id}',          [JobController::class, 'show'],     ['customer']);
$router->add('PUT',    '/customer/jobs/{id}',          [JobController::class, 'update'],   ['customer']);
$router->add('DELETE', '/customer/jobs/{id}',          [JobController::class, 'destroy'],  ['customer']);
$router->add('POST',   '/customer/jobs/{id}/publish',  [JobController::class, 'publish'],  ['customer']);
$router->add('GET',    '/customer/jobs/{id}/bids',     [JobController::class, 'bids'],     ['customer']);
$router->add('POST',   '/customer/jobs/{id}/hire',     [JobController::class, 'hire'],     ['customer']);
$router->add('POST',   '/customer/jobs/{id}/complete', [JobController::class, 'complete'], ['customer']);

// Freelance worker: the published jobs, their own bids, and declines.
// No "accept" route: an operator competes for a job by bidding, and it is the
// customer who awards it. Declining only marks the offer Declined for them.
$router->add('GET',  '/freelancer/job-offers',              [JobOfferController::class, 'jobOffers'],    ['freelance_worker']);
$router->add('POST', '/freelancer/job-offers/{id}/decline', [JobOfferController::class, 'declineOffer'], ['freelance_worker']);
$router->add('POST', '/freelancer/bids',                    [JobOfferController::class, 'placeBid'],     ['freelance_worker']);

// Freelance worker: persisted dashboard; unsupported history/payments
// tables exist. Same response shapes as the real endpoints â€” see the controller.
$router->add('GET',  '/freelancer/dashboard',                [FreelancerDashboardController::class, 'dashboard'],             ['freelance_worker']);
$router->add('GET',  '/freelancer/jobs',                     [FreelancerDashboardController::class, 'unavailable'],                  ['freelance_worker']);
$router->add('POST', '/freelancer/jobs/{id}/rating',         [FreelancerDashboardController::class, 'unavailable'],          ['freelance_worker']);
$router->add('GET',  '/freelancer/payments',                 [FreelancerDashboardController::class, 'unavailable'],              ['freelance_worker']);
$router->add('GET',  '/freelancer/invoices/{id}',            [FreelancerDashboardController::class, 'unavailable'],               ['freelance_worker']);
$router->add('GET',  '/freelancer/conversations',            [MessageController::class, 'conversations'],         ['freelance_worker']);
$router->add('GET',  '/freelancer/messages',                 [MessageController::class, 'messages'],              ['freelance_worker']);
$router->add('POST', '/freelancer/messages',                 [MessageController::class, 'sendMessage'],           ['freelance_worker']);
$router->add('GET',  '/freelancer/notifications',            [NotificationController::class, 'index'],         ['freelance_worker']);
$router->add('POST', '/freelancer/notifications/read',       [NotificationController::class, 'markRead'], ['freelance_worker']);
$router->add('GET',  '/freelancer/complaints',               [ComplaintController::class, 'index'],            ['freelance_worker']);
$router->add('POST', '/freelancer/complaints',               [ComplaintController::class, 'store'],       ['freelance_worker']);

// Complaint management: shared session-scoped APIs; reviewers only read, admin alone updates status.
$complaintUsers = array_keys(ComplaintModel::TARGET_ROLES);
$complaintReaders = array_merge($complaintUsers, ComplaintModel::REVIEWERS);
$router->add('GET', '/complaints/metadata', [ComplaintController::class, 'metadata'], $complaintReaders);
$router->add('GET', '/complaints/targets', [ComplaintController::class, 'targets'], $complaintUsers);
$router->add('GET', '/complaints', [ComplaintController::class, 'index'], $complaintReaders);
$router->add('POST', '/complaints', [ComplaintController::class, 'store'], $complaintUsers);
$router->add('GET', '/complaints/{id}', [ComplaintController::class, 'show'], $complaintReaders);
$router->add('GET', '/complaints/{id}/attachment', [ComplaintController::class, 'attachment'], $complaintReaders);
$router->add('POST', '/complaints/{id}/status', [ComplaintController::class, 'updateStatus'], ['admin']);
$router->add('POST', '/complaints/{id}/suspend-target', [ComplaintController::class, 'suspendTarget'], ['admin']);
$router->add('POST', '/complaints/{id}/ban-target', [ComplaintController::class, 'banTarget'], ['admin']);
$router->add('GET', '/complaints/{id}/sanctions', [ComplaintController::class, 'sanctionHistory'], ['admin']);
$router->add('POST', '/complaints/{id}/resolve', [ComplaintController::class, 'resolve'], ['admin']);
$router->add('POST', '/complaints/{id}/dismiss', [ComplaintController::class, 'dismiss'], ['admin']);
$router->add('POST', '/complaints/{id}/escalate', [ComplaintController::class, 'escalate'], ['admin']);
$router->add('GET', '/complaints/{id}/history', [ComplaintController::class, 'history'], $complaintReaders);
$router->add('POST', '/complaints/{id}/classification', [ComplaintController::class, 'classify'], ['admin']);

// Operational messaging: role gates select the portal; membership controls conversation access.
$router->add('GET', '/customer/conversations', [MessageController::class, 'conversations'], ['customer']);
$router->add('GET', '/customer/messages', [MessageController::class, 'messages'], ['customer']);
$router->add('POST', '/customer/messages', [MessageController::class, 'sendMessage'], ['customer']);
$router->add('GET', '/renting-party/conversations', [MessageController::class, 'conversations'], ['renting_party']);
$router->add('GET', '/renting-party/messages', [MessageController::class, 'messages'], ['renting_party']);
$router->add('POST', '/renting-party/messages', [MessageController::class, 'sendMessage'], ['renting_party']);
$router->add('GET', '/delivery-personnel/conversations', [MessageController::class, 'conversations'], ['delivery_personnel']);
$router->add('GET', '/delivery-personnel/messages', [MessageController::class, 'messages'], ['delivery_personnel']);
$router->add('POST', '/delivery-personnel/messages', [MessageController::class, 'sendMessage'], ['delivery_personnel']);
$router->add('GET', '/technician/conversations', [MessageController::class, 'conversations'], ['maintenance_tech']);
$router->add('GET', '/technician/messages', [MessageController::class, 'messages'], ['maintenance_tech']);
$router->add('POST', '/technician/messages', [MessageController::class, 'sendMessage'], ['maintenance_tech']);

// Discover operational counterparts and open a direct conversation.
$router->add('GET', '/customer/message-users', [MessageController::class, 'users'], ['customer']);
$router->add('POST', '/customer/conversations', [MessageController::class, 'startConversation'], ['customer']);
$router->add('GET', '/renting-party/message-users', [MessageController::class, 'users'], ['renting_party']);
$router->add('POST', '/renting-party/conversations', [MessageController::class, 'startConversation'], ['renting_party']);
$router->add('GET', '/freelancer/message-users', [MessageController::class, 'users'], ['freelance_worker']);
$router->add('POST', '/freelancer/conversations', [MessageController::class, 'startConversation'], ['freelance_worker']);
$router->add('GET', '/delivery-personnel/message-users', [MessageController::class, 'users'], ['delivery_personnel']);
$router->add('POST', '/delivery-personnel/conversations', [MessageController::class, 'startConversation'], ['delivery_personnel']);
$router->add('GET', '/technician/message-users', [MessageController::class, 'users'], ['maintenance_tech']);
$router->add('POST', '/technician/conversations', [MessageController::class, 'startConversation'], ['maintenance_tech']);

$router->add('GET', '/admin/users', [AdminUserController::class, 'index'], ['admin']);
$router->add('POST', '/admin/users/{id}/suspend', [AdminUserController::class, 'suspend'], ['admin']);
$router->add('POST', '/admin/users/{id}/ban', [AdminUserController::class, 'ban'], ['admin']);

$router->add('GET', '/admin/users/{id}/sanctions', [AdminUserController::class, 'history'], ['admin']);

// Integration Stage 3: self-service profiles and active-Admin credential review.
$profileRoles = ['customer','renting_party','maintenance_tech','delivery_personnel','area_manager','admin'];
$photoRoles = array_merge($profileRoles,['freelance_worker']);
$router->add('GET', '/profile', [ProfileController::class,'show'], $profileRoles);
$router->add('PUT', '/profile', [ProfileController::class,'update'], $profileRoles);
$router->add('GET', '/profile/photo', [ProfileController::class,'showPhoto'], $photoRoles);
$router->add('POST', '/profile/photo', [ProfileController::class,'uploadPhoto'], $photoRoles);
$router->add('DELETE', '/profile/photo', [ProfileController::class,'deletePhoto'], $photoRoles);
$router->add('GET', '/admin/documents', [AdminDocumentController::class,'index'], ['admin']);
$router->add('GET', '/admin/documents/{id}/file', [AdminDocumentController::class,'file'], ['admin']);
$router->add('POST', '/admin/documents/{id}/verify', [AdminDocumentController::class,'verify'], ['admin']);
$router->add('POST', '/admin/documents/{id}/reject', [AdminDocumentController::class,'reject'], ['admin']);

// Approved proposal B: customer-only persistent private saved equipment.
$router->add('GET', '/customer/wishlist', [WishlistController::class,'index'], ['customer']);
$router->add('POST', '/customer/wishlist', [WishlistController::class,'store'], ['customer']);
$router->add('DELETE', '/customer/wishlist/{equipment_id}', [WishlistController::class,'destroy'], ['customer']);

// Dishanthan audit: current Admin-only totals; unsupported rental metrics are null.
$router->add('GET', '/admin/dashboard', [AdminDashboardController::class,'index'], ['admin']);
$router->add('GET', '/area-manager/dashboard', [AreaDashboardController::class,'index'], ['area_manager']);
