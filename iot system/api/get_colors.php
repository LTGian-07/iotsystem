<?php
// api/get_colors.php - API lấy danh sách màu sắc
require_once '../config.php';
require_once '../db.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Initialize response
$response = [
    'success' => false,
    'message' => '',
    'colors' => [],
    'timestamp' => time()
];

try {
    // Get colors from database
    $colors = getColors(['status' => true], ['sort_order' => 1, 'name' => 1]);
    
    // Format colors for API response
    $formatted_colors = [];
    foreach ($colors as $color) {
        $formatted_colors[] = [
            'id' => (string)$color['_id'],
            'name' => $color['name'],
            'code' => $color['code'],
            'min_r' => $color['min_r'],
            'min_g' => $color['min_g'],
            'min_b' => $color['min_b'],
            'max_r' => $color['max_r'],
            'max_g' => $color['max_g'],
            'max_b' => $color['max_b']
        ];
    }
    
    $response['success'] = true;
    $response['message'] = 'Colors retrieved successfully';
    $response['colors'] = $formatted_colors;
    $response['count'] = count($formatted_colors);
    
    // Cache control headers
    header('Cache-Control: public, max-age=300'); // Cache for 5 minutes
    
} catch (Exception $e) {
    $response['message'] = $e->getMessage();
    logSystem('error', 'api', 'Colors API Error: ' . $e->getMessage());
    http_response_code(500);
}

// Return JSON response
echo json_encode($response);
?>