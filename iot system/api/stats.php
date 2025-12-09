<?php
// api/stats.php - API lấy thống kê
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

// Get query parameters
$period = $_GET['period'] ?? 'day'; // day, week, month, year
$date = $_GET['date'] ?? date('Y-m-d');
$format = $_GET['format'] ?? 'json'; // json, csv

// Calculate date range
$start_date = '';
$end_date = $date;

switch ($period) {
    case 'day':
        $start_date = $date;
        break;
    case 'week':
        $start_date = date('Y-m-d', strtotime($date . ' -6 days'));
        break;
    case 'month':
        $start_date = date('Y-m-d', strtotime($date . ' -30 days'));
        break;
    case 'year':
        $start_date = date('Y-m-d', strtotime($date . ' -365 days'));
        break;
}

try {
    // Get stats
    $start_time = new MongoDB\BSON\UTCDateTime(strtotime($start_date) * 1000);
    $end_time = new MongoDB\BSON\UTCDateTime(strtotime($end_date . ' 23:59:59') * 1000);
    
    $filter = ['created_at' => ['$gte' => $start_time, '$lte' => $end_time]];
    
    // Total products
    $total_products = countProducts($filter);
    
    // Color stats
    $color_stats = getProductStats($start_date, $end_date);
    
    // Time-based stats
    $products_col = Database::getCollection('products');
    
    $date_format = $period === 'day' ? '%H:00' : '%Y-%m-%d';
    $group_by = $period === 'day' 
        ? ['$hour' => '$created_at']
        : ['$dateToString' => ['format' => $date_format, 'date' => '$created_at']];
    
    $time_stats = $products_col->aggregate([
        ['$match' => $filter],
        ['$group' => [
            '_id' => $group_by,
            'count' => ['$sum' => 1],
            'avg_confidence' => ['$avg' => '$confidence']
        ]],
        ['$sort' => ['_id' => 1]]
    ])->toArray();
    
    // Confidence stats
    $confidence_stats = $products_col->aggregate([
        ['$match' => $filter],
        ['$group' => [
            '_id' => null,
            'avg' => ['$avg' => '$confidence'],
            'max' => ['$max' => '$confidence'],
            'min' => ['$min' => '$confidence']
        ]]
    ])->toArray();
    
    $avg_confidence = $confidence_stats[0]['avg'] ?? 0;
    $max_confidence = $confidence_stats[0]['max'] ?? 0;
    $min_confidence = $confidence_stats[0]['min'] ?? 100;
    
    // Prepare response
    $response = [
        'success' => true,
        'period' => $period,
        'date_range' => [
            'start' => $start_date,
            'end' => $end_date
        ],
        'total_products' => $total_products,
        'confidence' => [
            'average' => round($avg_confidence, 2),
            'maximum' => round($max_confidence, 2),
            'minimum' => round($min_confidence, 2)
        ],
        'color_distribution' => array_map(function($stat) use ($total_products) {
            return [
                'color_id' => (string)$stat['_id'],
                'name' => $stat['name'],
                'code' => $stat['code'],
                'count' => $stat['count'],
                'percentage' => $total_products > 0 ? round(($stat['count'] / $total_products) * 100, 2) : 0,
                'avg_confidence' => round($stat['avg_confidence'] ?? 0, 2)
            ];
        }, $color_stats),
        'time_series' => array_map(function($stat) {
            return [
                'time' => $stat['_id'],
                'count' => $stat['count'],
                'avg_confidence' => round($stat['avg_confidence'] ?? 0, 2)
            ];
        }, $time_stats),
        'timestamp' => time()
    ];
    
    // Output in requested format
    if ($format === 'csv') {
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="stats_' . $date . '_' . $period . '.csv"');
        
        $output = fopen('php://output', 'w');
        
        // Write headers
        fputcsv($output, ['Period', 'Start Date', 'End Date', 'Total Products', 'Avg Confidence']);
        fputcsv($output, [$period, $start_date, $end_date, $total_products, $avg_confidence]);
        
        fputcsv($output, []); // Empty line
        
        // Write color distribution
        fputcsv($output, ['Color Distribution']);
        fputcsv($output, ['Color Name', 'Count', 'Percentage', 'Avg Confidence']);
        foreach ($response['color_distribution'] as $color) {
            fputcsv($output, [$color['name'], $color['count'], $color['percentage'] . '%', $color['avg_confidence']]);
        }
        
        fputcsv($output, []); // Empty line
        
        // Write time series
        fputcsv($output, ['Time Series']);
        fputcsv($output, ['Time', 'Count', 'Avg Confidence']);
        foreach ($response['time_series'] as $time) {
            fputcsv($output, [$time['time'], $time['count'], $time['avg_confidence']]);
        }
        
        fclose($output);
        
    } else {
        // Default JSON output
        echo json_encode($response, JSON_PRETTY_PRINT);
    }
    
} catch (Exception $e) {
    $error_response = [
        'success' => false,
        'message' => $e->getMessage(),
        'timestamp' => time()
    ];
    
    http_response_code(500);
    echo json_encode($error_response);
}
?>