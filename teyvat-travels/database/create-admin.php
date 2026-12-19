<?php
declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'api' . DIRECTORY_SEPARATOR . 'db.php';

/* Reads and trims a line from the setup CLI when creating the first administrator. */
function promptLine(string $prompt): string
{
    if (function_exists('readline')) {
        $value = readline($prompt);
    } else {
        fwrite(STDOUT, $prompt);
        $value = fgets(STDIN);
    }

    if (!is_string($value)) {
        throw new RuntimeException('Could not read terminal input.');
    }
    return trim($value);
}

/* Reads an administrator password from the setup CLI, hiding it when the terminal supports secure input. */
function promptPassword(string $prompt): string
{
    if (DIRECTORY_SEPARATOR === '\\' && function_exists('proc_open')) {
        $systemRoot = getenv('SystemRoot');
        $powerShell = is_string($systemRoot)
            ? $systemRoot . '\\System32\\WindowsPowerShell\\v1.0\\powershell.exe'
            : '';
        if ($powerShell !== '' && is_file($powerShell)) {
            $script = '$secure = Read-Host -Prompt "'
                . str_replace('"', '""', $prompt)
                . '" -AsSecureString; $pointer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($secure); '
                . 'try { $plain = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($pointer); '
                . '[Console]::Out.Write([Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes($plain))) } '
                . 'finally { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($pointer) }';
            $process = proc_open(
                [$powerShell, '-NoProfile', '-Command', $script],
                [
                    0 => ['pipe', 'r'],
                    1 => ['pipe', 'w'],
                    2 => ['pipe', 'w'],
                ],
                $pipes
            );
            if (is_resource($process)) {
                fclose($pipes[0]);
                $encoded = stream_get_contents($pipes[1]);
                fclose($pipes[1]);
                stream_get_contents($pipes[2]);
                fclose($pipes[2]);
                $exitCode = proc_close($process);
                $decoded = is_string($encoded) ? base64_decode(trim($encoded), true) : false;
                if ($exitCode === 0 && is_string($decoded)) {
                    return $decoded;
                }
            }
        }
    } elseif (DIRECTORY_SEPARATOR === '/' && function_exists('shell_exec')) {
        $terminalMode = shell_exec('stty -g 2>/dev/null');
        if (is_string($terminalMode) && trim($terminalMode) !== '') {
            fwrite(STDOUT, $prompt);
            shell_exec('stty -echo');
            try {
                $value = fgets(STDIN);
            } finally {
                shell_exec('stty ' . escapeshellarg(trim($terminalMode)));
                fwrite(STDOUT, PHP_EOL);
            }
            if (!is_string($value)) {
                throw new RuntimeException('Could not read terminal input.');
            }
            return rtrim($value, "\r\n");
        }
    }

    fwrite(STDOUT, 'Password input will be visible in this terminal. ' . $prompt);
    $value = fgets(STDIN);
    if (!is_string($value)) {
        throw new RuntimeException('Could not read terminal input.');
    }
    return rtrim($value, "\r\n");
}

try {
    $username = promptLine('Admin username: ');
    if (!preg_match('/^[A-Za-z0-9._-]{1,50}$/', $username)) {
        fwrite(STDERR, "Use 1 to 50 letters, numbers, dots, underscores or hyphens for the username.\n");
        exit(1);
    }

    $email = strtolower(promptLine('Admin email: '));
    if (strlen($email) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        fwrite(STDERR, "A valid email address of 100 characters or fewer is required.\n");
        exit(1);
    }

    $role = promptLine('Role (Director/Admin) [Director]: ');
    $role = $role === '' ? 'Director' : ucfirst(strtolower($role));
    if (!in_array($role, ['Director', 'Admin'], true)) {
        fwrite(STDERR, "Role must be Director or Admin.\n");
        exit(1);
    }

    $pdo = database();
    $existingAccount = $pdo->prepare(
        'SELECT admin_id FROM users_admins
         WHERE username = :username OR email = :email LIMIT 1'
    );
    $existingAccount->execute(['username' => $username, 'email' => $email]);
    if ($existingAccount->fetch() !== false) {
        fwrite(STDERR, "An administrator with that username or email already exists.\n");
        exit(1);
    }

    $password = promptPassword('Admin password: ');
    $passwordLength = function_exists('mb_strlen')
        ? mb_strlen($password, 'UTF-8')
        : strlen($password);
    if ($passwordLength < 12) {
        fwrite(STDERR, "The password must be at least 12 characters.\n");
        exit(1);
    }

    $confirmation = promptPassword('Confirm admin password: ');
    if (!hash_equals($password, $confirmation)) {
        fwrite(STDERR, "The passwords did not match.\n");
        exit(1);
    }

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
    $createAccount = $pdo->prepare(
        'INSERT INTO users_admins (username, password_hash, email, role)
         VALUES (:username, :password_hash, :email, :role)'
    );
    $createAccount->execute([
        'username' => $username,
        'password_hash' => $passwordHash,
        'email' => $email,
        'role' => $role,
    ]);

    fwrite(STDOUT, "Admin account created.\n");
} catch (Throwable $exception) {
    logApiError($exception);
    fwrite(STDERR, "Admin account creation failed. Check the server log for details.\n");
    exit(1);
}
