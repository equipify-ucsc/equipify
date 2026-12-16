<?php
/**
 * Customer and renting-party sign-up, login, logout and "who am I". Thin: read input -> validate
 * -> call model/service -> respond.
 */

declare(strict_types=1);

require_once __DIR__ . '/../models/UserModel.php';
require_once __DIR__ . '/../models/LoginAttemptModel.php';
require_once __DIR__ . '/../services/CustomerRegistrationService.php';
require_once __DIR__ . '/../services/RentingPartyRegistrationService.php';
require_once __DIR__ . '/../services/FreelanceWorkerRegistrationService.php';
require_once __DIR__ . '/../models/RentingPartyModel.php';
require_once __DIR__ . '/../core/Upload.php';
require_once __DIR__ . '/ProfileController.php';

final class AuthController
{
    private const DISTRICTS = [
        'Ampara', 'Anuradhapura', 'Badulla', 'Batticaloa', 'Colombo', 'Galle', 'Gampaha',
        'Hambantota', 'Jaffna', 'Kalutara', 'Kandy', 'Kegalle', 'Kilinochchi', 'Kurunegala',
        'Mannar', 'Matale', 'Matara', 'Moneragala', 'Mullaitivu', 'Nuwara Eliya',
        'Polonnaruwa', 'Puttalam', 'Ratnapura', 'Trincomalee', 'Vavuniya',
    ];

    private const MAX_UPLOAD_BYTES = 2097152; // 2 MB per file (both ride in one JSON body)

    /** POST /auth/register — always creates a customer; role is never read from the request. */
    public static function register(array $params = []): void
    {
        $in = Router::jsonBody();

        $fullName = self::str($in, 'full_name');
        $email    = strtolower(self::str($in, 'email'));
        $phoneRaw = self::str($in, 'phone');
        $company  = self::str($in, 'company');
        $address  = self::str($in, 'address');
        $district = self::str($in, 'district');
        $password = is_string($in['password'] ?? null) ? $in['password'] : '';
        $confirm  = is_string($in['confirm_password'] ?? null) ? $in['confirm_password'] : '';

        $errors = [];
        $checks = [
            'full_name' => Validator::required($fullName, 'Full name') ?? Validator::maxLength($fullName, 150, 'Full name'),
            'email'     => Validator::email($email),
            'phone'     => Validator::phone($phoneRaw),
            'company'   => Validator::maxLength($company, 150, 'Company name'),
            'address'   => Validator::required($address, 'Address') ?? Validator::maxLength($address, 255, 'Address'),
            'district'  => Validator::oneOf($district, self::DISTRICTS, 'district'),
            'password'  => Validator::password($password),
        ];
        foreach ($checks as $field => $message) {
            if ($message !== null) {
                $errors[$field] = $message;
            }
        }
        if (!isset($errors['password']) && $password !== $confirm) {
            $errors['confirm_password'] = 'Passwords do not match.';
        }
        if (($in['terms'] ?? false) !== true) {
            $errors['terms'] = 'You must accept the Terms of Service and Privacy Policy.';
        }

        $phone = isset($errors['phone']) ? '' : (string) Validator::normalizePhone($phoneRaw);

        if (!isset($errors['email']) && UserModel::emailExists($email)) {
            $errors['email'] = 'An account with this email already exists.';
        }
        if (!isset($errors['phone']) && UserModel::phoneExists($phone)) {
            $errors['phone'] = 'An account with this phone number already exists.';
        }
        if ($errors !== []) {
            Response::error('Please fix the highlighted fields.', 422, $errors);
        }

        try {
            $userId = CustomerRegistrationService::register([
                'email'     => $email,
                'password'  => $password,
                'full_name' => $fullName,
                'phone'     => $phone,
                'address'   => $address,
                'district'  => $district,
                'company'   => $company === '' ? null : $company,
            ]);
        } catch (PDOException $e) {
            // Lost a race with another sign-up for the same email/phone.
            if ($e->getCode() === '23000') {
                Response::error('An account with this email or phone number already exists.', 422);
            }
            throw $e;
        }

        Auth::login($userId, 'customer');
        Response::ok(['user_id' => $userId, 'role' => 'customer', 'full_name' => $fullName], 201);
    }

    /**
     * POST /auth/register/renting-party — always creates a renting party (pending
     * verification); role is never read from the request. The BR certificate and
     * optional logo are base64 inside the JSON body, see core/Upload.php.
     */
    public static function registerRentingParty(array $params = []): void
    {
        $in = Router::jsonBody();

        $businessName = self::str($in, 'business_name');
        $ownerName    = self::str($in, 'owner_name');
        $regNo        = self::str($in, 'reg_no');
        $email        = strtolower(self::str($in, 'email'));
        $phoneRaw     = self::str($in, 'phone');
        $district     = self::str($in, 'district');
        $address      = self::str($in, 'address');
        $password     = is_string($in['password'] ?? null) ? $in['password'] : '';
        $confirm      = is_string($in['confirm_password'] ?? null) ? $in['confirm_password'] : '';

        $errors = [];
        $checks = [
            'business_name' => Validator::required($businessName, 'Business name') ?? Validator::maxLength($businessName, 150, 'Business name'),
            'owner_name'    => Validator::required($ownerName, 'Owner name') ?? Validator::maxLength($ownerName, 150, 'Owner name'),
            'reg_no'        => Validator::required($regNo, 'Registration number') ?? Validator::maxLength($regNo, 50, 'Registration number'),
            'email'         => Validator::email($email),
            'phone'         => Validator::phone($phoneRaw),
            'district'      => Validator::oneOf($district, self::DISTRICTS, 'district'),
            'address'       => Validator::required($address, 'Business address') ?? Validator::maxLength($address, 255, 'Business address'),
            'password'      => Validator::password($password),
        ];
        foreach ($checks as $field => $message) {
            if ($message !== null) {
                $errors[$field] = $message;
            }
        }
        if (!isset($errors['password']) && $password !== $confirm) {
            $errors['confirm_password'] = 'Passwords do not match.';
        }
        if (($in['terms'] ?? false) !== true) {
            $errors['terms'] = 'You must accept the Terms of Service and Privacy Policy.';
        }

        $certificate = Upload::prepare($in['br_certificate'] ?? null, Upload::DOCUMENTS, self::MAX_UPLOAD_BYTES, 'Registration certificate');
        if (is_string($certificate)) {
            $errors['br_certificate'] = $certificate;
        }
        $logo = null;
        if (($in['logo'] ?? null) !== null) {
            $logo = Upload::prepare($in['logo'], Upload::IMAGES, self::MAX_UPLOAD_BYTES, 'Business logo');
            if (is_string($logo)) {
                $errors['logo'] = $logo;
                $logo = null;
            }
        }

        $phone = isset($errors['phone']) ? '' : (string) Validator::normalizePhone($phoneRaw);

        if (!isset($errors['email']) && UserModel::emailExists($email)) {
            $errors['email'] = 'An account with this email already exists.';
        }
        if (!isset($errors['phone']) && UserModel::phoneExists($phone)) {
            $errors['phone'] = 'An account with this phone number already exists.';
        }
        if (!isset($errors['reg_no']) && RentingPartyModel::regNoExists($regNo)) {
            $errors['reg_no'] = 'A business with this registration number is already registered.';
        }
        if ($errors !== []) {
            Response::error('Please fix the highlighted fields.', 422, $errors);
        }

        try {
            $userId = RentingPartyRegistrationService::register([
                'email'         => $email,
                'password'      => $password,
                'owner_name'    => $ownerName,
                'phone'         => $phone,
                'business_name' => $businessName,
                'reg_no'        => $regNo,
                'address'       => $address,
                'district'      => $district,
            ], $certificate, $logo);
        } catch (PDOException $e) {
            // Lost a race with another sign-up for the same email/phone/registration number.
            if ($e->getCode() === '23000') {
                Response::error('An account with this email, phone number or registration number already exists.', 422);
            }
            throw $e;
        }

        Auth::login($userId, 'renting_party');
        Response::ok(['user_id' => $userId, 'role' => 'renting_party', 'full_name' => $ownerName], 201);
    }

    /**
     * POST /auth/register/freelance-worker — always creates a freelance worker
     * (equipment operator); role is never read from the request. Freelancers are
     * the only staff-side role with public sign-up: unlike technicians and
     * delivery personnel nobody registers them, so there is no `registered_by`.
     * The account starts `verification_status = 'pending'` and the worker uploads
     * credentials afterwards from the Credentials page.
     */
    public static function registerFreelanceWorker(array $params = []): void
    {
        $in = Router::jsonBody();

        $fullName   = self::str($in, 'full_name');
        $email      = strtolower(self::str($in, 'email'));
        $phoneRaw   = self::str($in, 'phone');
        $nicRaw     = self::str($in, 'nic_number');
        $address    = self::str($in, 'address');
        $district   = self::str($in, 'district');
        $bio        = self::str($in, 'bio');
        $experience = $in['years_experience'] ?? null;
        $password   = is_string($in['password'] ?? null) ? $in['password'] : '';
        $confirm    = is_string($in['confirm_password'] ?? null) ? $in['confirm_password'] : '';

        $errors = [];
        $checks = [
            'full_name'        => Validator::required($fullName, 'Full name') ?? Validator::maxLength($fullName, 150, 'Full name'),
            'email'            => Validator::email($email),
            'phone'            => Validator::phone($phoneRaw),
            'nic_number'       => Validator::nic($nicRaw),
            'address'          => Validator::required($address, 'Address') ?? Validator::maxLength($address, 255, 'Address'),
            'district'         => Validator::oneOf($district, self::DISTRICTS, 'district'),
            'bio'              => Validator::maxLength($bio, 2000, 'Bio'),
            'years_experience' => Validator::intRange($experience, 0, 70, 'Years of experience'),
            'password'         => Validator::password($password),
        ];
        foreach ($checks as $field => $message) {
            if ($message !== null) {
                $errors[$field] = $message;
            }
        }
        if (!isset($errors['password']) && $password !== $confirm) {
            $errors['confirm_password'] = 'Passwords do not match.';
        }
        if (($in['terms'] ?? false) !== true) {
            $errors['terms'] = 'You must accept the Terms of Service and Privacy Policy.';
        }

        $phone = isset($errors['phone']) ? '' : (string) Validator::normalizePhone($phoneRaw);
        $nic   = isset($errors['nic_number']) ? '' : (string) Validator::normalizeNic($nicRaw);

        if (!isset($errors['email']) && UserModel::emailExists($email)) {
            $errors['email'] = 'An account with this email already exists.';
        }
        if (!isset($errors['phone']) && UserModel::phoneExists($phone)) {
            $errors['phone'] = 'An account with this phone number already exists.';
        }
        if (!isset($errors['nic_number']) && UserModel::nicExists($nic)) {
            $errors['nic_number'] = 'An account with this NIC number already exists.';
        }
        if ($errors !== []) {
            Response::error('Please fix the highlighted fields.', 422, $errors);
        }

        try {
            $userId = FreelanceWorkerRegistrationService::register([
                'email'            => $email,
                'password'         => $password,
                'full_name'        => $fullName,
                'phone'            => $phone,
                'nic_number'       => $nic,
                'address'          => $address,
                'district'         => $district,
                'bio'              => $bio === '' ? null : $bio,
                'years_experience' => ($experience === null || $experience === '') ? null : (int) $experience,
            ]);
        } catch (PDOException $e) {
            // Lost a race with another sign-up for the same email/phone/NIC.
            if ($e->getCode() === '23000') {
                Response::error('An account with this email, phone number or NIC already exists.', 422);
            }
            throw $e;
        }

        Auth::login($userId, 'freelance_worker');
        Response::ok(['user_id' => $userId, 'role' => 'freelance_worker', 'full_name' => $fullName], 201);
    }

    /** POST /auth/login */
    public static function login(array $params = []): void
    {
        $in       = Router::jsonBody();
        $email    = strtolower(self::str($in, 'email'));
        $password = is_string($in['password'] ?? null) ? $in['password'] : '';

        // Each login page only signs in its own kind of account; omitted = customer.
        $role = $in['portal'] ?? 'customer';
        $portals = ['customer', 'renting_party', 'freelance_worker', 'delivery_personnel', 'maintenance_tech', 'area_manager', 'admin'];
        if (!in_array($role, $portals, true)) {
            Response::error('Unknown login portal.', 422);
        }

        if (Validator::email($email) !== null || $password === '') {
            Response::error('Enter your email and password.', 422);
        }

        // Trust only the direct peer, never client-supplied forwarding headers.
        $ip = filter_var($_SERVER['REMOTE_ADDR'] ?? '', FILTER_VALIDATE_IP) ?: null;
        if (LoginAttemptModel::blocked($email, $ip)) {
            header('Retry-After: 900');
            Response::error('Too many login attempts. Please try again later.', 429);
        }
        $user = UserModel::findByEmail($email);
        // Public fixture passwords must never authenticate imported test users
        // in an application database, even if a test dump was copied there.
        if ($user !== null && preg_match('/@(week1|week3|week4|areas)\.test\z/i', $email, $fixture)) {
            $production = in_array(strtolower((string) getenv('EQUIPIFY_ENV')), ['prod', 'production'], true)
                || in_array(strtolower((string) getenv('APP_ENV')), ['prod', 'production'], true);
            $database = (string) getDbConnection()->query('SELECT DATABASE()')->fetchColumn();
            if ($production || !preg_match('/\Aequipify_' . $fixture[1] . '_test_[a-z0-9_]+\z/', $database)) {
                $user = null;
            }
        }

        // Verify against a dummy hash for unknown emails so response time doesn't
        // reveal which emails are registered.
        $hash = $user['password_hash'] ?? '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
        $valid = password_verify($password, $hash);

        // Same message for unknown email, wrong password and accounts of another role.
        if ($user === null || !$valid || $user['role'] !== $role) {
            LoginAttemptModel::record($email, $user === null ? null : (int) $user['user_id'], false, $ip, 'invalid_credentials');
            Response::error('Incorrect email or password.', 401);
        }
        if ($user['account_status'] !== 'active') {
            LoginAttemptModel::record($email, (int) $user['user_id'], false, $ip, 'inactive_account');
            Response::error('This account is not active. Please contact support.', 403);
        }

        $userId = (int) $user['user_id'];
        LoginAttemptModel::record($email, $userId, true, $ip, null);
        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            UserModel::updatePasswordHash($userId, password_hash($password, PASSWORD_DEFAULT));
        }
        UserModel::touchLastLogin($userId);
        Auth::login($userId, $role);

        Response::ok(['user_id' => $userId, 'role' => $role, 'full_name' => $user['full_name']]);
    }

    /** POST /auth/logout */
    public static function logout(array $params = []): void
    {
        Auth::logout();
        Response::ok(null);
    }

    /** GET /auth/me — 401 when there is no valid session. */
    public static function me(array $params = []): void
    {
        $userId = Auth::userId();
        $user = $userId === null ? null : UserModel::findById($userId);

        if ($user === null || $user['account_status'] !== 'active' || $user['role'] !== Auth::role()) {
            if ($userId !== null) {
                Auth::logout();
            }
            Response::error('Please log in to continue.', 401);
        }

        // What every page's topbar shows: a renting party is known by its
        // business name, everyone else by their own name.
        $displayName = $user['full_name'];
        if ($user['role'] === 'renting_party') {
            $business    = RentingPartyModel::findDetails((int) $user['user_id']);
            $displayName = $business['business_name'] ?? $displayName;
        }

        Response::ok([
            'user_id'      => (int) $user['user_id'],
            'role'         => $user['role'],
            'full_name'    => $user['full_name'],
            'display_name' => $displayName,
            'email'        => $user['email'],
            'district'     => $user['district'],
            'photo_url'    => ProfileController::photoUrl(UserModel::profilePhotoPath((int) $user['user_id'])),
        ]);
    }

    /** Trimmed string input, or '' when missing / not a string. */
    private static function str(array $in, string $key): string
    {
        return is_string($in[$key] ?? null) ? trim($in[$key]) : '';
    }
}
