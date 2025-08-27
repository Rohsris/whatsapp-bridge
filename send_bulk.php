<?php
// send_bulk.php
// Run: php send_bulk.php

// ✅ Replace USER_ID with your actual Firebase user ID
$firebaseUrl = 'https://my-first-project-cebc3-default-rtdb.firebaseio.com/hrias-users/23PGdRgmCZe22xmLx0scbIvoFxA3/leads.json';
$nodeApiUrl = 'http://localhost:3000/send';
$apiKey = 'testapiforwhatsapp'; // must match .env in Node
$template = "Hi {{fullName}}, this is a quick test message from Rohit. Reply STOP to opt-out.";

// Fetch leads from Firebase Realtime DB
function fetchLeads($url) {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $resp = curl_exec($ch);
    if (curl_errno($ch)) {
        echo "Error fetching leads: " . curl_error($ch) . PHP_EOL;
        return [];
    }
    curl_close($ch);

    $data = json_decode($resp, true);
    if (!$data) return [];

    $leads = [];
    // Now $data is all the leadKeys under /USER_ID/leads
    foreach ($data as $leadKey => $item) {
        if (isset($item['phone'])) {
            $leads[] = [
                'fullName' => $item['fullName'] ?? 'there',
                'phone' => $item['phone']
            ];
        }
    }
    return $leads;
}

$leads = fetchLeads($firebaseUrl);
if (empty($leads)) {
    echo "No leads found at $firebaseUrl\n";
    exit(0);
}

foreach ($leads as $lead) {
    $phone = preg_replace('/\D/', '', $lead['phone']);
    if (strlen($phone) < 8) {
        echo "Skipping invalid phone: " . ($lead['phone'] ?? 'NULL') . PHP_EOL;
        continue;
    }

    $message = str_replace('{{fullName}}', $lead['fullName'], $template);

    $payload = json_encode(['to' => $phone, 'message' => $message]);

    $ch = curl_init($nodeApiUrl);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
        'X-API-KEY: ' . $apiKey
    ]);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    $resp = curl_exec($ch);

    if (curl_errno($ch)) {
        echo "Error sending to $phone: " . curl_error($ch) . PHP_EOL;
    } else {
        echo "Sent to $phone: $resp" . PHP_EOL;
    }
    curl_close($ch);

    // ⏳ wait between messages (anti-spam)
    sleep(4);
}
