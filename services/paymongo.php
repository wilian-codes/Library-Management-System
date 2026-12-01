<?php
// Talks to PayMongo (hosted checkout, test mode only). No rules of ours are here.

/** The test key from the config, or null. A live key is refused, so no real money can ever move. */
function paymongo_key(): ?string
{
    $key = load_config()['paymongo_secret_key'] ?? '';

    return is_string($key) && str_starts_with($key, 'sk_test_') ? $key : null;
}

/** 'https://api.paymongo.com', or a fake server on this PC for tests. */
function paymongo_address(): string
{
    $address = load_config()['paymongo_address'] ?? '';

    return is_string($address) && preg_match('#^http://127\.0\.0\.1:\d+$#D', $address) ? $address : 'https://api.paymongo.com';
}

/** Returns [HTTP code, decoded answer]. Throws if PayMongo can't be reached or answers nonsense. */
function paymongo_request(string $method, string $path, ?array $attributes = null, string $idempotencyKey = ''): array
{
    $key = paymongo_key() ?? throw new RuntimeException('No PayMongo test key is set.');
    $headers = ['Accept: application/json', 'Content-Type: application/json'];
    if ($idempotencyKey !== '') {
        $headers[] = "Idempotency-Key: $idempotencyKey";   // sending it twice creates only one
    }

    $request = curl_init(paymongo_address() . $path);
    curl_setopt_array($request, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_USERPWD => "$key:",
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | (paymongo_address() === 'https://api.paymongo.com' ? 0 : CURLPROTO_HTTP),
        CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA,   // use Windows' own certificate list
    ]);
    if ($attributes !== null) {
        curl_setopt($request, CURLOPT_POSTFIELDS, json_encode(['data' => ['attributes' => $attributes]], JSON_THROW_ON_ERROR));
    }

    $body = curl_exec($request);
    $code = curl_getinfo($request, CURLINFO_RESPONSE_CODE);
    $answer = is_string($body) ? json_decode($body, true) : null;

    if ($code === 0 || !is_array($answer)) {
        throw new RuntimeException("PayMongo could not be reached (code $code).");
    }

    return [$code, $answer];
}

/** Reads a checkout session. Throws if it isn't a test session, or not the one we asked for. */
function read_checkout(array $answer, ?string $expectedId = null): array
{
    $id = $answer['data']['id'] ?? null;
    $attributes = $answer['data']['attributes'] ?? null;

    if (!is_string($id) || !preg_match('/^cs_\w{1,90}$/D', $id) || !is_array($attributes) || ($expectedId !== null && $id !== $expectedId)) {
        throw new RuntimeException('PayMongo sent an unexpected answer.');
    }
    if (($attributes['livemode'] ?? null) !== false) {
        throw new RuntimeException('This is not a PayMongo test session.');
    }

    // Only PayMongo's own checkout page, so nobody is sent anywhere else.
    $url = is_string($attributes['checkout_url'] ?? null) ? $attributes['checkout_url'] : '';
    $isSafe = preg_match('#^https://checkout\.paymongo\.com/#', $url) || (paymongo_address() !== 'https://api.paymongo.com' && str_starts_with($url, paymongo_address() . '/'));

    $paid = null;
    foreach (is_array($attributes['payments'] ?? null) ? $attributes['payments'] : [] as $payment) {
        if (($payment['attributes']['status'] ?? null) === 'paid') {
            $paid = ['amount' => $payment['attributes']['amount'] ?? null, 'currency' => $payment['attributes']['currency'] ?? null];
        }
    }

    return ['id' => $id, 'status' => $attributes['status'] ?? null, 'url' => $isSafe ? $url : null, 'paid' => $paid];
}

/** $centavos: 10000 is ₱100. Nothing about the member is sent. */
function create_checkout(string $name, int $centavos, string $reference, string $successUrl, string $cancelUrl): array
{
    [$code, $answer] = paymongo_request('POST', '/v1/checkout_sessions', [
        'line_items' => [['name' => $name, 'amount' => $centavos, 'currency' => 'PHP', 'quantity' => 1]],
        'payment_method_types' => ['card', 'gcash', 'paymaya'],   // not qrph: in test mode it still makes real QR codes
        'reference_number' => $reference,
        'description' => $name,
        'send_email_receipt' => false,
        'success_url' => $successUrl,
        'cancel_url' => $cancelUrl,
    ], $reference);

    if ($code < 200 || $code > 299) {
        throw new RuntimeException("PayMongo refused the checkout (code $code): " . ($answer['errors'][0]['code'] ?? 'unknown'));
    }

    $checkout = read_checkout($answer);

    return $checkout['url'] !== null ? $checkout : throw new RuntimeException('PayMongo sent no checkout page.');
}

/** Null if PayMongo doesn't know this session. */
function get_checkout(string $id): ?array
{
    [$code, $answer] = paymongo_request('GET', '/v1/checkout_sessions/' . rawurlencode($id));

    if ($code === 404) {
        return null;
    }

    return $code === 200 ? read_checkout($answer, $id) : throw new RuntimeException("PayMongo did not give the checkout (code $code).");
}

/** False when PayMongo refuses: already expired, already paid, or a payment is being processed. */
function expire_checkout(string $id): bool
{
    [$code] = paymongo_request('POST', '/v1/checkout_sessions/' . rawurlencode($id) . '/expire');

    if ($code !== 400 && ($code < 200 || $code > 299)) {
        throw new RuntimeException("PayMongo did not expire the checkout (code $code).");
    }

    return $code !== 400;
}
