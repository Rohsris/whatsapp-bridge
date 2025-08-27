<?php
// send_bulk.php
// Allow requests from React frontend
header("Access-Control-Allow-Origin: http://localhost:3001");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

// Handle preflight OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

header("Content-Type: application/json");

$firebaseBase = 'https://my-first-project-cebc3-default-rtdb.firebaseio.com/hrias-users/23PGdRgmCZe22xmLx0scbIvoFxA3';
$nodeApiUrl   = 'http://localhost:3000/send';
$apiKey       = 'testapiforwhatsapp'; // must match Node .env API_KEY

$input = json_decode(file_get_contents("php://input"), true);
if (!$input || empty($input['recipients']) || empty($input['templateId']) || empty($input['source'])) {
    http_response_code(400);
    echo json_encode(["error" => "Invalid input"]);
    exit;
}

$recipients = $input['recipients'];
$templateId = $input['templateId'];
$source     = $input['source']; // "ai" or "self"

// --- Fetch template from Firebase ---
$templatePath = "$firebaseBase/whatsappTemplates/$source/$templateId.json";
$ch = curl_init($templatePath);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$templateResp = curl_exec($ch);
curl_close($ch);

$templateData = json_decode($templateResp, true);
if (!$templateData || (empty($templateData['body']) && empty($templateData['bodyHtml']))) {
    http_response_code(404);
    echo json_encode(["error" => "Template not found"]);
    exit;
}

// --- Convert HTML → WhatsApp markdown ---
function htmlToWhatsappFormat($html)
{
    $text = $html;
    $text = preg_replace('/<b>(.*?)<\/b>/i', '*$1*', $text);
    $text = preg_replace('/<i>(.*?)<\/i>/i', '_$1_', $text);
    $text = preg_replace('/<u>(.*?)<\/u>/i', '_$1_', $text); // underline → italic fallback
    $text = preg_replace('/<br\s*\/?>/i', "\n", $text);
    $text = preg_replace('/<\/p>/i', "\n\n", $text);
    $text = preg_replace('/<\/div>/i', "\n", $text);
    $text = strip_tags($text);
    return trim($text);
}

// Prefer bodyHtml if available
$templateBody = !empty($templateData['bodyHtml'])
    ? htmlToWhatsappFormat($templateData['bodyHtml'])
    : $templateData['body'];

// Get image (if any) from template
$templateImage = !empty($templateData['image']) ? $templateData['image'] : null;

// --- Send to each recipient ---
// --- Send to each recipient ---
$results = [];
foreach ($recipients as $phone) {
    $phone = preg_replace('/\D/', '', $phone);
    if (strlen($phone) < 8) continue;

    // Replace placeholders
    $message = str_replace(
        ["{{fullName}}", "{{phone}}"],
        ["there", $phone], // TODO: fetch real name if available
        $templateBody
    );

    // --- STRUCTURED PAYLOAD ---
    if ($templateImage) {
        // send image with caption (caption = formatted body text)
        $payloadArr = [
            'to'   => $phone,
            'type' => 'image',
            'image' => [
                'url'     => $templateImage,
                'caption' => $message
            ]
        ];
    } else {
        // send only text
        $payloadArr = [
            'to'   => $phone,
            'type' => 'text',
            'text' => [
                'body' => $message
            ]
        ];
    }


    $payload = json_encode($payloadArr);

    $ch = curl_init($nodeApiUrl);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
        'X-API-KEY: ' . $apiKey
    ]);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    $resp = curl_exec($ch);
    curl_close($ch);

    $results[] = ["phone" => $phone, "resp" => $resp];
    sleep(3); // ⏳ anti-spam delay
}

echo json_encode(["status" => "done", "results" => $results]);
