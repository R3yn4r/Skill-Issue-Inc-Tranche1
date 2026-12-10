<?php
declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'api' . DIRECTORY_SEPARATOR . 'db.php';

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
    $email = strtolower(promptLine('Admin email: '));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        fwrite(STDERR, "A valid email address is required.\n");
        exit(1);
    }

    $pdo = database();
    $existingAccount = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
    $existingAccount->execute(['email' => $email]);
    if ($existingAccount->fetch() !== false) {
        fwrite(STDERR, "An account with that email already exists.\n");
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
        'INSERT INTO users (role, full_name, email, phone, password_hash)
         VALUES (:role, :full_name, :email, NULL, :password_hash)'
    );
    $createAccount->execute([
        'role' => 'admin',
        'full_name' => 'Teyvat Travels Admin',
        'email' => $email,
        'password_hash' => $passwordHash,
    ]);

    fwrite(STDOUT, "Admin account created.\n");
} catch (Throwable $exception) {
    logApiError($exception);
    fwrite(STDERR, "Admin account creation failed. Check the server log for details.\n");
    exit(1);
}
