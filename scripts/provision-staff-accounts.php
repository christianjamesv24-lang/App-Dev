<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit();
}

require_once dirname(__DIR__) . '/includes/functions.php';
/** @var mysqli $conn */
$conn = $GLOBALS['conn'];

function readSecret(string $prompt): string
{
    fwrite(STDOUT, $prompt);

    if (PHP_OS_FAMILY === 'Windows') {
        $secret = shell_exec(
            'powershell -NoProfile -Command "$secure = Read-Host -AsSecureString; '
            . '$pointer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($secure); '
            . 'try { [Runtime.InteropServices.Marshal]::PtrToStringBSTR($pointer) } '
            . 'finally { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($pointer) }"'
        );
        if (!is_string($secret)) {
            throw new RuntimeException('Unable to securely read input from this terminal.');
        }
        return rtrim($secret, "\r\n");
    }

    $terminalState = trim((string) shell_exec('stty -g'));
    if ($terminalState === '') {
        throw new RuntimeException('Unable to securely read input from this terminal.');
    }

    exec('stty -echo');
    try {
        $secret = fgets(STDIN);
        if ($secret === false) {
            throw new RuntimeException('Unable to read input from this terminal.');
        }
        return rtrim($secret, "\r\n");
    } finally {
        exec('stty ' . escapeshellarg($terminalState));
        fwrite(STDOUT, PHP_EOL);
    }
}

function readNewPassword(string $accountName): string
{
    while (true) {
        $password = readSecret($accountName . ' password (at least ' . MIN_PASSWORD_LENGTH . ' characters): ');
        $confirmation = readSecret('Confirm ' . $accountName . ' password: ');
        if (!isValidPassword($password)) {
            fwrite(STDERR, 'Password must be at least ' . MIN_PASSWORD_LENGTH . " characters.\n");
            continue;
        }
        if (!hash_equals($password, $confirmation)) {
            fwrite(STDERR, "Passwords do not match; try again.\n");
            continue;
        }
        return $password;
    }
}

$accounts = [
    [
        'username' => 'maria.santos',
        'email' => 'maria.santos@test.com',
        'fullname' => 'Maria Santos',
        'role' => 'assistant',
    ],
    [
        'username' => 'pedro.lim',
        'email' => 'pedro.lim@test.com',
        'fullname' => 'Pedro Lim',
        'role' => 'assistant',
    ],
    [
        'username' => 'owner',
        'email' => 'owner@test.com',
        'fullname' => 'Bakery Owner',
        'role' => 'admin',
    ],
];

foreach ($accounts as &$account) {
    $password = readNewPassword($account['fullname']);
    $account['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
    if (!is_string($account['password_hash'])) {
        throw new RuntimeException('Unable to hash an account password.');
    }
    unset($password);
}
unset($account);

$conn->begin_transaction();
try {
    $check = $conn->prepare(
        'SELECT id, username, email, role, is_active FROM users
         WHERE username = ? OR email = ? LIMIT 1 FOR UPDATE'
    );
    $insert = $conn->prepare(
        'INSERT INTO users (username, password, email, fullname, role, is_active)
         VALUES (?, ?, ?, ?, ?, 1)'
    );
    $created = [];
    $existing = [];

    foreach ($accounts as $account) {
        $check->bind_param('ss', $account['username'], $account['email']);
        $check->execute();
        $row = $check->get_result()->fetch_assoc();
        if ($row) {
            if (
                $row['username'] !== $account['username']
                || $row['email'] !== $account['email']
                || $row['role'] !== $account['role']
                || (int) $row['is_active'] !== 1
            ) {
                throw new RuntimeException('A target username or email conflicts with an existing account.');
            }
            $existing[] = $account['email'];
            continue;
        }

        $insert->bind_param(
            'sssss',
            $account['username'],
            $account['password_hash'],
            $account['email'],
            $account['fullname'],
            $account['role']
        );
        $insert->execute();
        $created[] = $account['email'];
    }

    $conn->commit();
} catch (Throwable $error) {
    $conn->rollback();
    throw $error;
}

fwrite(STDOUT, 'Created ' . count($created) . ' account(s); left ' . count($existing) . " existing account(s) unchanged.\n");
