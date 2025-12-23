<?php
// Enable Error Reporting for Debugging
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Log errors to a file for easier viewing
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/../php_error.log');

// CORS
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

// 1. Check for MongoDB Extension
if (!extension_loaded('mongodb')) {
    $msg = 'Critical Error: The PHP "mongodb" extension is not enabled in your php.ini file.';
    error_log($msg);
    http_response_code(500);
    echo json_encode(['error' => $msg]);
    exit;
}

// 2. Check for Vendor / Composer
if (!file_exists(__DIR__ . '/../vendor/autoload.php')) {
    $msg = 'Critical Error: "vendor/autoload.php" not found. please run "composer install" in ' . realpath(__DIR__ . '/../');
    error_log($msg);
    http_response_code(500);
    echo json_encode(['error' => $msg]);
    exit;
}

require __DIR__ . '/../vendor/autoload.php';

// 3. Load Env
$mongoUri = null;
$dbName = 'placement'; // Default
$collName = 'datas';   // Default
$usersCollName = 'users'; // Default

$envPath = __DIR__ . '/../.env';
if (file_exists($envPath)) {
    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (strpos($line, '=') !== false && substr(trim($line), 0, 1) !== '#') {
            list($name, $value) = explode('=', $line, 2);
            $name = trim($name);
            $value = trim($value);

            if ($name === 'MONGO_URI')
                $mongoUri = $value;
            if ($name === 'MONGODB_DATABASE')
                $dbName = $value;
            if ($name === 'MONGODB_COLLECTION')
                $collName = $value;
        }
    }
}

if (!$mongoUri) {
    // Check if user set it in server environment variables
    $mongoUri = getenv('MONGO_URI');
}

if (!$mongoUri) {
    $msg = 'Configuration Error: MONGO_URI is not set in ' . $envPath;
    error_log($msg);
    http_response_code(500);
    echo json_encode(['error' => $msg]);
    exit;
}

try {
    // 4. Connect
    $client = new MongoDB\Client($mongoUri);
    $database = $client->selectDatabase($dbName);
    $collection = $database->selectCollection($collName);
    $usersCollection = $database->selectCollection($usersCollName);
    $sessionsCollection = $database->selectCollection('sessions');

    // Polyfill getallheaders if needed
    if (!function_exists('getallheaders')) {
        function getallheaders()
        {
            $headers = [];
            foreach ($_SERVER as $name => $value) {
                if (substr($name, 0, 5) == 'HTTP_') {
                    $headers[str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($name, 5)))))] = $value;
                }
            }
            return $headers;
        }
    }

    $method = $_SERVER['REQUEST_METHOD'];
    $action = $_GET['action'] ?? '';

    // Helper: Generate Token
    function generateToken()
    {
        return bin2hex(random_bytes(32));
    }

    // Helper: Verify Token
    function verifyToken($headers, $sessionsCollection)
    {
        $authHeader = $headers['Authorization'] ?? $headers['authorization'] ?? '';
        if (preg_match('/Bearer\s(\S+)/', $authHeader, $matches)) {
            $token = $matches[1];
            $session = $sessionsCollection->findOne(['token' => $token]);
            if ($session && (!isset($session['expires_at']) || $session['expires_at'] > new MongoDB\BSON\UTCDateTime())) {
                return $session['user_id']; // Return strictly trusted user ID
            }
        }
        return false;
    }

    // Route
    if ($method === 'GET' && $action === 'load') {
        // SECURE: Verify Token
        $headers = getallheaders();
        $userId = verifyToken($headers, $sessionsCollection);

        if (!$userId) {
            http_response_code(401);
            echo json_encode(['error' => 'Unauthorized']);
            exit;
        }

        $docId = 'board-' . $userId;
        $result = $collection->findOne(['_id' => $docId]);

        if ($result && isset($result['data'])) {
            echo json_encode($result['data']);
        } else {
            echo json_encode(null);
        }
    } elseif ($method === 'POST' && $action === 'save') {
        // SECURE: Verify Token
        $headers = getallheaders();
        $userId = verifyToken($headers, $sessionsCollection);

        if (!$userId) {
            http_response_code(401);
            echo json_encode(['error' => 'Unauthorized']);
            exit;
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if ($input === null)
            throw new Exception("Invalid JSON received");

        $boardData = $input['data'] ?? null;
        if (!$boardData) {
            http_response_code(400);
            echo json_encode(['error' => 'Board Data required']);
            exit;
        }

        $docId = 'board-' . $userId;
        $result = $collection->updateOne(
            ['_id' => $docId],
            ['$set' => ['data' => $boardData]],
            ['upsert' => true]
        );

        echo json_encode(['success' => true]);
    } elseif ($method === 'POST' && $action === 'register') {
        // Register User
        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input || !isset($input['email']) || !isset($input['password'])) {
            http_response_code(400);
            echo json_encode(['error' => 'Email and password required']);
            exit;
        }

        // Check availability
        $existing = $usersCollection->findOne(['email' => $input['email']]);
        if ($existing) {
            http_response_code(409);
            echo json_encode(['error' => 'User already exists']);
            exit;
        }

        // Create User
        $newUser = [
            'name' => $input['name'] ?? 'User',
            'email' => $input['email'],
            'password' => password_hash($input['password'], PASSWORD_BCRYPT),
            'created_at' => new MongoDB\BSON\UTCDateTime()
        ];
        $usersCollection->insertOne($newUser);

        echo json_encode(['success' => true, 'msg' => 'Registration successful']);
    } elseif ($method === 'POST' && $action === 'login') {
        // Login User
        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input || !isset($input['email']) || !isset($input['password'])) {
            http_response_code(400);
            echo json_encode(['error' => 'Email and password required']);
            exit;
        }

        $user = $usersCollection->findOne(['email' => $input['email']]);
        if ($user && password_verify($input['password'], $user['password'])) {
            // Generate Session
            $token = generateToken();
            $sessionsCollection->insertOne([
                'token' => $token,
                'user_id' => (string) $user['_id'],
                'created_at' => new MongoDB\BSON\UTCDateTime(),
                'expires_at' => new MongoDB\BSON\UTCDateTime((time() + 86400 * 7) * 1000) // 7 days
            ]);

            echo json_encode([
                'success' => true,
                'token' => $token, // Send token to client
                'user' => [
                    'id' => (string) $user['_id'], // ID still useful for UI, but not trusted for auth
                    'name' => $user['name'],
                    'email' => $user['email']
                ]
            ]);
        } else {
            http_response_code(401);
            echo json_encode(['error' => 'Invalid credentials']);
        }
    } elseif ($method === 'POST' && $action === 'google_login') {
        // Google Login
        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input || empty($input['credential'])) {
            http_response_code(400);
            echo json_encode(['error' => 'No credential provided']);
            exit;
        }

        // Verify ID Token via Google Endpoint
        $url = 'https://oauth2.googleapis.com/tokeninfo?id_token=' . $input['credential'];
        $response = @file_get_contents($url);
        $payload = $response ? json_decode($response, true) : null;

        if (!$payload || isset($payload['error_description'])) {
            http_response_code(401);
            echo json_encode(['error' => 'Invalid Google Token']);
            exit;
        }

        $email = $payload['email'];
        $name = $payload['name'];

        // Find or Create User
        $user = $usersCollection->findOne(['email' => $email]);
        if (!$user) {
            $newUser = [
                'name' => $name,
                'email' => $email,
                'password' => null, // No password for Google users
                'google_id' => $payload['sub'],
                'created_at' => new MongoDB\BSON\UTCDateTime()
            ];
            $result = $usersCollection->insertOne($newUser);
            $userId = (string) $result->getInsertedId();
        } else {
            $userId = (string) $user['_id'];
        }

        // Generate Session
        $token = generateToken();
        $sessionsCollection->insertOne([
            'token' => $token,
            'user_id' => $userId,
            'created_at' => new MongoDB\BSON\UTCDateTime(),
            'expires_at' => new MongoDB\BSON\UTCDateTime((time() + 86400 * 7) * 1000) // 7 days
        ]);

        echo json_encode([
            'success' => true,
            'token' => $token,
            'user' => [
                'id' => $userId,
                'name' => $name,
                'email' => $email
            ]
        ]);
    } else {
        // Test/Ping route
        if ($action === 'ping') {
            $command = new MongoDB\Driver\Command(['ping' => 1]);
            $client->getManager()->executeCommand('admin', $command);
            echo json_encode(['success' => true, 'msg' => 'MongoDB Connection OK']);
        } else {
            echo json_encode(['error' => 'Invalid action/method']);
        }
    }

} catch (Exception $e) {
    error_log('MongoDB Exception: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
?>