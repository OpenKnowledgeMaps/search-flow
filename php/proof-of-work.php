<?php
/**
 * Creates a single-use proof-of-work challenge and stores it
 * in the current PHP session.
 *
 * Expired challenges are removed and the number of pending
 * challenges per session is limited.
 */
function createSearchChallenge(
    string $service,
    int $difficulty = 14,
    int $expiration = 180,
    int $max_pending = 20
): array {
    $challenge = bin2hex(random_bytes(32));
    $now = time();

    // Remove expired challenges
    $_SESSION['search_pow'] = array_filter(
        $_SESSION['search_pow'] ?? [],
        function ($entry) use ($now) {
            return $entry['expires'] >= $now;
        }
    );

    // Limit pending challenges per session
    while (count($_SESSION['search_pow']) >= $max_pending) {
        array_shift($_SESSION['search_pow']);
    }

    // Create the challenge
    $search_pow = [
        'challenge' => $challenge,
        'difficulty' => $difficulty,
        'expires' => $now + $expiration,
        'service' => $service
    ];

    // Store the challenge in the session
    $_SESSION['search_pow'][$challenge] = $search_pow;

    return $search_pow;
}

/**
 * Checks whether the current client's IP address
 * is exempt from the proof-of-work requirement.
 *
 * Supports individual IPv4 and IPv6 addresses.
 */
function isProofOfWorkExempt(array $ini_array): bool
{
    $excluded_ips =
        $ini_array['proof_of_work']['excluded_ips'] ?? [];

    $client_ip = $_SERVER['REMOTE_ADDR'] ?? '';

    if (!filter_var($client_ip, FILTER_VALIDATE_IP)) {
        return false;
    }

    $client_address = inet_pton($client_ip);

    foreach ((array) $excluded_ips as $excluded_ip) {
        if (!filter_var($excluded_ip, FILTER_VALIDATE_IP)) {
            continue;
        }

        if ($client_address === inet_pton($excluded_ip)) {
            return true;
        }
    }

    return false;
}
?>