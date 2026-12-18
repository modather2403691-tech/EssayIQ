<?php
function essayiq_google_oauth_setting(string $name): string
{
    $value = getenv($name);
    if (is_string($value) && $value !== '') {
        return $value;
    }
    return defined($name) ? trim((string) constant($name)) : '';
}

function essayiq_google_oauth_config(): ?array
{
    $localConfig = __DIR__ . '/config.local.php';
    if (is_file($localConfig)) {
        require_once $localConfig;
    }

    $clientId = essayiq_google_oauth_setting('ESSAYIQ_GOOGLE_CLIENT_ID');
    $clientSecret = essayiq_google_oauth_setting('ESSAYIQ_GOOGLE_CLIENT_SECRET');
    $redirectUri = essayiq_google_oauth_setting('ESSAYIQ_GOOGLE_REDIRECT_URI');
    $parts = parse_url($redirectUri);
    if ($clientId === '' || $clientSecret === '' || filter_var($redirectUri, FILTER_VALIDATE_URL) === false ||
        !is_array($parts) || !in_array(strtolower((string) ($parts['scheme'] ?? '')), ['https', 'http'], true) ||
        empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
        return null;
    }

    if (strtolower((string) $parts['scheme']) !== 'https' && !in_array(strtolower((string) $parts['host']), ['localhost', '127.0.0.1', '::1'], true)) {
        return null;
    }

    return ['client_id' => $clientId, 'client_secret' => $clientSecret, 'redirect_uri' => $redirectUri];
}

function essayiq_google_http_request(string $url, array $options): array
{
    if (!function_exists('curl_init')) {
        throw new RuntimeException('Google sign-in requires PHP cURL.');
    }

    $curl = curl_init($url);
    curl_setopt_array($curl, $options + [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);
    $body = curl_exec($curl);
    $error = curl_error($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);

    if (!is_string($body)) {
        error_log('EssayIQ Google OAuth request failed: ' . $error);
        throw new RuntimeException('Google sign-in could not reach Google. Try again later.');
    }

    $response = json_decode($body, true);
    if ($status < 200 || $status >= 300 || !is_array($response)) {
        error_log('EssayIQ Google OAuth returned HTTP ' . $status . '.');
        throw new RuntimeException('Google sign-in could not be completed. Check the OAuth configuration and try again.');
    }

    return $response;
}