<?php
// api/add_product.php - API thêm sản phẩm từ IoT device
require_once '../config.php';
require_once '../db.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-API-Key');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Initialize response
$response = [
    'success' => false,
    'message' => '',
    'product_id' => null,
    'timestamp' => time()
];

try {
    // Check request method
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Only POST method is allowed');
    }
    
    // Get input data
    $input = json_decode(file_get_contents('php://input'), true);
    
    // If no JSON input, try form data
    if (json_last_error() !== JSON_ERROR_NONE) {
        $input = $_POST;
    }
    
    // Validate required fields
    $required_fields = ['rgb_r', 'rgb_g', 'rgb_b'];
    foreach ($required_fields as $field) {
        if (!isset($input[$field])) {
            throw new Exception("Missing required field: $field");
        }
    }
    
    // Get RGB values
    $rgb_r = (int)$input['rgb_r'];
    $rgb_g = (int)$input['rgb_g'];
    $rgb_b = (int)$input['rgb_b'];
    
    // Validate RGB range
    if ($rgb_r < 0 || $rgb_r > 255 || $rgb_g < 0 || $rgb_g > 255 || $rgb_b < 0 || $rgb_b > 255) {
        throw new Exception('RGB values must be between 0-255');
    }
    
    // Auto-detect color if not provided
    if (isset($input['color_id']) && !empty($input['color_id'])) {
        $color_id = $input['color_id'];
    } else {
        // Detect color from RGB
        $detected_color = detectColorFromRGB($rgb_r, $rgb_g, $rgb_b);
        if ($detected_color) {
            $color_id = (string)$detected_color['_id'];
        } else {
            // Use default color or throw error
            throw new Exception('Cannot detect color from RGB values');
        }
    }
    
    // Prepare product data
    $product_data = [
        'color_id' => $color_id,
        'rgb_r' => $rgb_r,
        'rgb_g' => $rgb_g,
        'rgb_b' => $rgb_b,
        'confidence' => isset($input['confidence']) ? (float)$input['confidence'] : 95.0,
        'batch_code' => $input['batch_code'] ?? generateBatchCode(),
        'line_id' => isset($input['line_id']) ? (int)$input['line_id'] : 1
    ];
    
    // Validate confidence
    if ($product_data['confidence'] < 0 || $product_data['confidence'] > 100) {
        throw new Exception('Confidence must be between 0-100');
    }
    
    // Add product to database
    $product_id = addProduct($product_data);
    
    if ($product_id) {
        $response['success'] = true;
        $response['message'] = 'Product added successfully';
        $response['product_id'] = $product_id;
        $response['detected_color'] = isset($detected_color) ? $detected_color['name'] : null;
        
        // Log successful API call
        logSystem('info', 'api', 'Product added via API: ' . $product_id);
        
        http_response_code(201);
    } else {
        throw new Exception('Failed to add product to database');
    }
    
} catch (Exception $e) {
    $response['message'] = $e->getMessage();
    logSystem('error', 'api', 'API Error: ' . $e->getMessage());
    http_response_code(400);
}

// Return JSON response
echo json_encode($response);
?>