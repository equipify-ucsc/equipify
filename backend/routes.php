<?php
/**
 * One line per endpoint: method, path, handler, allowed roles (omit = public).
 * Loaded by api/index.php with $router in scope.
 */

declare(strict_types=1);

// Auth
$router->add('POST', '/auth/register', [AuthController::class, 'register']);
$router->add('POST', '/auth/register/renting-party', [AuthController::class, 'registerRentingParty']);
$router->add('POST', '/auth/register/freelance-worker', [AuthController::class, 'registerFreelanceWorker']);
$router->add('POST', '/auth/login',   [AuthController::class, 'login']);
$router->add('POST', '/auth/logout',   [AuthController::class, 'logout']);
$router->add('GET',  '/auth/me',       [AuthController::class, 'me']);

// Forgot password. Public by necessity -- whoever needs these cannot log in.
// Admins are excluded inside the controller, not here, so an admin address
// gets the same answer as an unknown one.
$router->add('POST', '/auth/forgot-password', [PasswordResetController::class, 'request']);
$router->add('GET',  '/auth/reset-password',  [PasswordResetController::class, 'check']);
$router->add('POST', '/auth/reset-password',  [PasswordResetController::class, 'reset']);

// Own profile (every role but the freelance worker, which has /freelancer/profile)
// and own profile photo (every role). Always the signed-in user; see ProfileController.
$router->add('GET',    '/profile',       [ProfileController::class, 'show'],        ['customer', 'renting_party', 'maintenance_tech', 'delivery_personnel', 'area_manager', 'admin']);
$router->add('PUT',    '/profile',       [ProfileController::class, 'update'],      ['customer', 'renting_party', 'maintenance_tech', 'delivery_personnel', 'area_manager', 'admin']);
$router->add('GET',    '/profile/photo', [ProfileController::class, 'showPhoto'],   ['customer', 'renting_party', 'freelance_worker', 'maintenance_tech', 'delivery_personnel', 'area_manager', 'admin']);
$router->add('POST',   '/profile/photo', [ProfileController::class, 'uploadPhoto'], ['customer', 'renting_party', 'freelance_worker', 'maintenance_tech', 'delivery_personnel', 'area_manager', 'admin']);
$router->add('DELETE', '/profile/photo', [ProfileController::class, 'deletePhoto'], ['customer', 'renting_party', 'freelance_worker', 'maintenance_tech', 'delivery_personnel', 'area_manager', 'admin']);

// Admin: area manager registration (no public sign-up for this role)
$router->add('GET',  '/admin/area-managers', [AreaManagerController::class, 'index'], ['admin']);
$router->add('POST', '/admin/area-managers', [AreaManagerController::class, 'store'], ['admin']);

// Admin: areas, the districts they cover, and which area a manager runs.
$router->add('GET',  '/admin/areas',                   [AreaController::class, 'index'],         ['admin']);
$router->add('POST', '/admin/areas',                   [AreaController::class, 'store'],         ['admin']);
$router->add('PUT',  '/admin/areas/{id}',              [AreaController::class, 'update'],        ['admin']);
$router->add('PUT',  '/admin/area-managers/{id}/area', [AreaController::class, 'assignManager'], ['admin']);

// Admin: every non-admin account, and the account-status decision (suspend,
// ban, deactivate, reactivate). Used by Complaints & Users and Area Managers.
$router->add('GET',  '/admin/users',             [AdminUserController::class, 'index'],        ['admin']);
$router->add('POST', '/admin/users/{id}/status', [AdminUserController::class, 'updateStatus'], ['admin']);

// Admin: credential-document verification. The file endpoint streams the
// stored document inline so the page can open it in a new tab.
$router->add('GET',  '/admin/documents',             [AdminDocumentController::class, 'index'],  ['admin']);
$router->add('GET',  '/admin/documents/{id}/file',   [AdminDocumentController::class, 'file'],   ['admin']);
$router->add('POST', '/admin/documents/{id}/verify', [AdminDocumentController::class, 'verify'], ['admin']);
$router->add('POST', '/admin/documents/{id}/reject', [AdminDocumentController::class, 'reject'], ['admin']);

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
$router->add('GET',  '/area-manager/delivery-personnel', [DeliveryPersonnelController::class, 'index'], ['area_manager']);
$router->add('POST', '/area-manager/delivery-personnel', [DeliveryPersonnelController::class, 'store'], ['area_manager']);
$router->add('GET',  '/area-manager/technicians',        [MaintenanceTechController::class, 'index'],   ['area_manager']);
$router->add('POST', '/area-manager/technicians',        [MaintenanceTechController::class, 'store'],   ['area_manager']);
$router->add('GET',  '/area-manager/staff/{id}',              [AreaStaffController::class, 'show'],               ['area_manager']);
$router->add('GET',  '/area-manager/staff/{id}/photo',        [AreaStaffController::class, 'photo'],              ['area_manager']);
$router->add('PUT',  '/area-manager/staff/{id}/availability', [AreaStaffController::class, 'updateAvailability'], ['area_manager']);

// Area manager: delivery fleet. Removing a vehicle with delivery history
// retires it instead of deleting it; restore brings it back.
$router->add('GET',    '/area-manager/vehicles',              [VehicleController::class, 'index'],   ['area_manager']);
$router->add('POST',   '/area-manager/vehicles',              [VehicleController::class, 'store'],   ['area_manager']);
$router->add('GET',    '/area-manager/vehicles/{id}',         [VehicleController::class, 'show'],    ['area_manager']);
$router->add('PUT',    '/area-manager/vehicles/{id}',         [VehicleController::class, 'update'],  ['area_manager']);
$router->add('DELETE', '/area-manager/vehicles/{id}',         [VehicleController::class, 'destroy'], ['area_manager']);
$router->add('POST',   '/area-manager/vehicles/{id}/restore', [VehicleController::class, 'restore'], ['area_manager']);

// Area manager: the delivery requests of their area, and who makes each trip.
$router->add('GET',  '/area-manager/deliveries',              [AreaDeliveryController::class, 'index'],   ['area_manager']);
$router->add('GET',  '/area-manager/deliveries/{id}/options', [AreaDeliveryController::class, 'options'], ['area_manager']);
$router->add('POST', '/area-manager/deliveries/{id}/assign',  [AreaDeliveryController::class, 'assign'],  ['area_manager']);
$router->add('POST', '/area-manager/deliveries/{id}/cancel',  [AreaDeliveryController::class, 'cancel'],  ['area_manager']);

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

// Rentals: customer side (Vidmantha). See docs/rental-api-contract.md, part B.
$router->add('POST', '/customer/rentals/quote',       [RentalController::class, 'quote'],  ['customer']);
$router->add('GET',  '/customer/rentals',             [RentalController::class, 'index'],  ['customer']);
$router->add('POST', '/customer/rentals',             [RentalController::class, 'store'],  ['customer']);
$router->add('GET',  '/customer/rentals/{id}',        [RentalController::class, 'show'],   ['customer']);
$router->add('POST', '/customer/rentals/{id}/cancel', [RentalController::class, 'cancel'], ['customer']);

// Rental agreement: the customer reads it and signs with an emailed code (Vidmantha)
$router->add('GET',  '/customer/rentals/{id}/agreement',      [RentalAgreementController::class, 'show'],    ['customer']);
$router->add('POST', '/customer/rentals/{id}/agreement/otp',  [RentalAgreementController::class, 'sendOtp'], ['customer']);
$router->add('POST', '/customer/rentals/{id}/agreement/sign', [RentalAgreementController::class, 'sign'],    ['customer']);

// Handover: the customer confirms the condition check and gets their code (Vidmantha)
$router->add('GET',  '/customer/rentals/{id}/inspection',                  [RentalHandoverController::class, 'showInspection'], ['customer']);
$router->add('GET',  '/customer/rentals/{id}/inspection/photos/{photoId}', [RentalHandoverController::class, 'photo'],          ['customer']);
$router->add('POST', '/customer/rentals/{id}/inspection/acknowledge',      [RentalHandoverController::class, 'acknowledge'],    ['customer']);
$router->add('GET',  '/customer/rentals/{id}/handover-code',               [RentalHandoverController::class, 'showCode'],       ['customer']);
$router->add('POST', '/customer/rentals/{id}/handover-code',               [RentalHandoverController::class, 'renewCode'],      ['customer']);

// Return: the customer chooses how, reads the check made afterwards, and answers a
// damage claim (Vidmantha)
$router->add('POST', '/customer/rentals/{id}/return-logistics',                   [RentalReturnController::class, 'choose'],         ['customer']);
$router->add('GET',  '/customer/rentals/{id}/return-code',                        [RentalReturnController::class, 'showCode'],       ['customer']);
$router->add('POST', '/customer/rentals/{id}/return-code',                        [RentalReturnController::class, 'renewCode'],      ['customer']);
$router->add('GET',  '/customer/rentals/{id}/return-inspection',                  [RentalReturnController::class, 'showInspection'], ['customer']);
$router->add('GET',  '/customer/rentals/{id}/return-inspection/photos/{photoId}', [RentalReturnController::class, 'photo'],          ['customer']);
$router->add('GET',  '/customer/rentals/{id}/damage-claim',                       [RentalReturnController::class, 'showClaim'],      ['customer']);
$router->add('POST', '/customer/rentals/{id}/damage-claim/accept',                [RentalReturnController::class, 'acceptClaim'],    ['customer']);
$router->add('POST', '/customer/rentals/{id}/damage-claim/dispute',               [RentalReturnController::class, 'disputeClaim'],   ['customer']);

// Changing the dates of a running rental: extension and early return (Vidmantha)
$router->add('GET',  '/customer/rentals/{id}/change-requests',                   [RentalChangeController::class, 'index'],  ['customer']);
$router->add('POST', '/customer/rentals/{id}/change-requests',                   [RentalChangeController::class, 'store'],  ['customer']);
$router->add('POST', '/customer/rentals/{id}/change-requests/quote',             [RentalChangeController::class, 'quote'],  ['customer']);
$router->add('POST', '/customer/rentals/{id}/change-requests/{changeId}/cancel', [RentalChangeController::class, 'cancel'], ['customer']);

// Reviews: rating the other party of finished work, and the ratings a user has
// received (Vidmantha). Who may rate whom is in ReviewService.
$router->add('GET',  '/reviews', [ReviewController::class, 'index'], ['customer', 'renting_party', 'freelance_worker', 'delivery_personnel']);
$router->add('POST', '/reviews', [ReviewController::class, 'store'], ['customer', 'renting_party', 'freelance_worker', 'delivery_personnel']);

// Payments: the PayHere checkout, and PayHere's own call that confirms it, which
// is public because its signature is checked instead of a session (Peiris).
$router->add('POST', '/payments/checkout',            [PaymentController::class, 'checkout'], ['customer']);
$router->add('POST', PaymentController::NOTIFY_PATH,  [PaymentController::class, 'notify']);

// Customer: payment history, and an invoice for whoever it was issued to (Vidmantha)
$router->add('GET', '/customer/payments',           [PaymentController::class, 'index'],   ['customer']);
$router->add('GET', '/customer/payments/{orderId}', [PaymentController::class, 'show'],    ['customer']);
$router->add('GET', '/invoices/{id}',               [PaymentController::class, 'invoice'], ['customer', 'renting_party']);

// Rentals: renting party side (Rangajeewa)
$router->add('GET',  '/renting-party/rentals',             [RentingPartyRentalController::class, 'index'],  ['renting_party']);
$router->add('GET',  '/renting-party/rentals/{id}',        [RentingPartyRentalController::class, 'show'],   ['renting_party']);
$router->add('POST', '/renting-party/rentals/{id}/accept', [RentingPartyRentalController::class, 'accept'], ['renting_party']);
$router->add('POST', '/renting-party/rentals/{id}/reject', [RentingPartyRentalController::class, 'reject'], ['renting_party']);

// Changing the dates of a running rental: the renting party's answer (Rangajeewa)
$router->add('GET',  '/renting-party/rentals/{id}/change-requests',                    [RentingPartyRentalController::class, 'changes'],       ['renting_party']);
$router->add('POST', '/renting-party/rentals/{id}/change-requests/{changeId}/approve', [RentingPartyRentalController::class, 'approveChange'], ['renting_party']);
$router->add('POST', '/renting-party/rentals/{id}/change-requests/{changeId}/reject',  [RentingPartyRentalController::class, 'rejectChange'],  ['renting_party']);

// Handover: the renting party records the condition check, and enters the
// customer's code when they collect it themselves (Rangajeewa)
$router->add('GET',  '/renting-party/rentals/{id}/inspection',                  [RentingPartyHandoverController::class, 'showInspection'],  ['renting_party']);
$router->add('GET',  '/renting-party/rentals/{id}/inspection/photos/{photoId}', [RentingPartyHandoverController::class, 'photo'],           ['renting_party']);
$router->add('POST', '/renting-party/rentals/{id}/inspection',                  [RentingPartyHandoverController::class, 'storeInspection'], ['renting_party']);
$router->add('POST', '/renting-party/rentals/{id}/handover',                    [RentingPartyHandoverController::class, 'handOver'],        ['renting_party']);

// Return: the renting party enters the customer's return code when they bring it
// back themselves, and inspects the equipment (Rangajeewa)
$router->add('POST', '/renting-party/rentals/{id}/return',                             [RentingPartyHandoverController::class, 'takeBack'],              ['renting_party']);
$router->add('GET',  '/renting-party/rentals/{id}/return-inspection',                  [RentingPartyHandoverController::class, 'showReturnInspection'],  ['renting_party']);
$router->add('GET',  '/renting-party/rentals/{id}/return-inspection/photos/{photoId}', [RentingPartyHandoverController::class, 'returnPhoto'],           ['renting_party']);
$router->add('POST', '/renting-party/rentals/{id}/return-inspection',                  [RentingPartyHandoverController::class, 'storeReturnInspection'], ['renting_party']);

// Admin: damage mediation. Compares both condition checks and divides the
// deposit, which closes the rental (Peiris)
$router->add('GET',  '/admin/damage-claims',                         [AdminDamageClaimController::class, 'index'],  ['admin']);
$router->add('GET',  '/admin/damage-claims/{id}',                    [AdminDamageClaimController::class, 'show'],   ['admin']);
$router->add('GET',  '/admin/damage-claims/{id}/before/{photoId}',   [AdminDamageClaimController::class, 'photoBefore'], ['admin']);
$router->add('GET',  '/admin/damage-claims/{id}/after/{photoId}',    [AdminDamageClaimController::class, 'photoAfter'],  ['admin']);
$router->add('POST', '/admin/damage-claims/{id}/settle',             [AdminDamageClaimController::class, 'settle'], ['admin']);

// Wishlist (Vidmantha)
$router->add('GET',    '/wishlist',               [WishlistController::class, 'index'],   ['customer']);
$router->add('GET',    '/wishlist/ids',           [WishlistController::class, 'ids'],     ['customer']);
$router->add('POST',   '/wishlist',               [WishlistController::class, 'store'],   ['customer']);
$router->add('DELETE', '/wishlist/{equipmentId}', [WishlistController::class, 'destroy'], ['customer']);

// Freelance worker: the published jobs, their own bids, and declines.
// No "accept" route: an operator competes for a job by bidding, and it is the
// customer who awards it. Declining only marks the offer Declined for them.
$router->add('GET',  '/freelancer/job-offers',              [JobOfferController::class, 'jobOffers'],    ['freelance_worker']);
$router->add('POST', '/freelancer/job-offers/{id}/decline', [JobOfferController::class, 'declineOffer'], ['freelance_worker']);
$router->add('POST', '/freelancer/bids',                    [JobOfferController::class, 'placeBid'],     ['freelance_worker']);

// Freelance worker: placeholder data until the job history/payments/messaging
// tables exist. Same response shapes as the real endpoints — see the controller.
$router->add('GET',  '/freelancer/dashboard',                [FreelanceWorkerMockController::class, 'dashboard'],             ['freelance_worker']);
$router->add('GET',  '/freelancer/jobs',                     [FreelanceWorkerMockController::class, 'jobs'],                  ['freelance_worker']);
$router->add('POST', '/freelancer/jobs/{id}/rating',         [FreelanceWorkerMockController::class, 'rateCustomer'],          ['freelance_worker']);
$router->add('GET',  '/freelancer/payments',                 [FreelanceWorkerMockController::class, 'payments'],              ['freelance_worker']);
$router->add('GET',  '/freelancer/invoices/{id}',            [FreelanceWorkerMockController::class, 'invoice'],               ['freelance_worker']);
$router->add('GET',  '/freelancer/conversations',            [FreelanceWorkerMockController::class, 'conversations'],         ['freelance_worker']);
$router->add('GET',  '/freelancer/messages',                 [FreelanceWorkerMockController::class, 'messages'],              ['freelance_worker']);
$router->add('POST', '/freelancer/messages',                 [FreelanceWorkerMockController::class, 'sendMessage'],           ['freelance_worker']);

// Notifications: every role's own feed, written by NotificationService::notify().
$router->add('GET', '/notifications',        [NotificationController::class, 'index'],    ['customer', 'renting_party', 'freelance_worker', 'maintenance_tech', 'delivery_personnel', 'area_manager', 'admin']);
$router->add('PUT', '/notifications/read',   [NotificationController::class, 'markRead'], ['customer', 'renting_party', 'freelance_worker', 'maintenance_tech', 'delivery_personnel', 'area_manager', 'admin']);
$router->add('GET', '/notifications/counts', [NotificationController::class, 'counts'],   ['customer', 'renting_party', 'freelance_worker', 'maintenance_tech', 'delivery_personnel', 'area_manager', 'admin']);

// Complaints: every role that can file one sees its own; admins work on all of them (Dishanthan)
$router->add('GET',  '/complaints',               [ComplaintController::class, 'index'],    ['customer', 'renting_party', 'freelance_worker', 'maintenance_tech', 'delivery_personnel']);
$router->add('POST', '/complaints',               [ComplaintController::class, 'store'],    ['customer', 'renting_party', 'freelance_worker', 'maintenance_tech', 'delivery_personnel']);
$router->add('GET',  '/complaints/{id}/evidence', [ComplaintController::class, 'evidence'], ['customer', 'renting_party', 'freelance_worker', 'maintenance_tech', 'delivery_personnel']);

$router->add('GET',  '/admin/complaints',                 [AdminComplaintController::class, 'index'],        ['admin']);
$router->add('GET',  '/admin/complaints/{id}',            [AdminComplaintController::class, 'show'],         ['admin']);
$router->add('GET',  '/admin/complaints/{id}/evidence',   [AdminComplaintController::class, 'evidence'],     ['admin']);
$router->add('PUT',  '/admin/complaints/{id}/assessment', [AdminComplaintController::class, 'assess'],       ['admin']);
$router->add('POST', '/admin/complaints/{id}/status',     [AdminComplaintController::class, 'updateStatus'], ['admin']);
$router->add('POST', '/admin/complaints/{id}/account',    [AdminComplaintController::class, 'actOnAccount'], ['admin']);

// The dashboards of the admin and the area manager (Dishanthan)
$router->add('GET', '/admin/dashboard',        [DashboardController::class, 'admin'], ['admin']);
$router->add('GET', '/area-manager/dashboard', [DashboardController::class, 'area'],  ['area_manager']);

// Messaging for the roles whose tables do not
// exist yet. The rows come from backend/fixtures/*.json through the normal
// API, so these pages are written against real endpoints — see the controllers.
// Paths are role-neutral (like /profile above) because the resources are
// per-user: widening them to another role is adding a string to the array.
$router->add('GET',  '/conversations',        [MessageController::class, 'indexConversations'], ['delivery_personnel', 'maintenance_tech']);
$router->add('POST', '/conversations',        [MessageController::class, 'storeConversation'],  ['delivery_personnel', 'maintenance_tech']);
$router->add('GET',  '/conversations/{id}',   [MessageController::class, 'showConversation'],   ['delivery_personnel', 'maintenance_tech']);
$router->add('GET',  '/messages',             [MessageController::class, 'index'],              ['delivery_personnel', 'maintenance_tech']);
$router->add('POST', '/messages',             [MessageController::class, 'store'],              ['delivery_personnel', 'maintenance_tech']);
$router->add('GET',  '/messaging/contacts',   [MessageController::class, 'contacts'],           ['delivery_personnel', 'maintenance_tech']);


// Delivery personnel: the trips assigned to them, and the ones they have finished (Vidmantha)
$router->add('GET',  '/delivery-personnel/deliveries',             [DeliveryController::class, 'index'],        ['delivery_personnel']);
$router->add('GET',  '/delivery-personnel/deliveries/history',     [DeliveryController::class, 'history'],      ['delivery_personnel']);
$router->add('POST', '/delivery-personnel/deliveries/{id}/status', [DeliveryController::class, 'updateStatus'], ['delivery_personnel']);

// Maintenance technician: booked appointments.
$router->add('GET',  '/appointments',             [AppointmentController::class, 'index'],        ['maintenance_tech']);
$router->add('PUT',  '/appointments/{id}/status', [AppointmentController::class, 'updateStatus'], ['maintenance_tech']);
