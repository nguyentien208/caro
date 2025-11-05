<?php
function logRequest($message) {
    $timestamp = date('Y-m-d H:i:s');
    $logEntry = "[$timestamp] $message\n";
    file_put_contents('debug.log', $logEntry, FILE_APPEND | LOCK_EX);
}

logRequest("Debug script started");

// Test basic PHP functionality
try {
    logRequest("Testing basic JSON output...");
    $test = json_encode(['test' => 'success']);
    logRequest("JSON encode result: " . $test);
} catch (Exception $e) {
    logRequest("JSON encode error: " . $e->getMessage());
}

// Test file operations
try {
    logRequest("Testing file operations...");
    $testData = ['debug' => true, 'time' => time()];
    $result = file_put_contents('test_data.json', json_encode($testData));
    logRequest("File write result: " . ($result ? 'SUCCESS' : 'FAILED'));
    
    if (file_exists('test_data.json')) {
        $readData = file_get_contents('test_data.json');
        logRequest("File read result: " . $readData);
        unlink('test_data.json'); // Clean up
    }
} catch (Exception $e) {
    logRequest("File operation error: " . $e->getMessage());
}

logRequest("Debug script completed");

header('Content-Type: application/json');
echo json_encode([
    'success' => true,
    'message' => 'Debug completed, check debug.log for details'
]);
?>