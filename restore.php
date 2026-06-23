<?php
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 0);

$backupDir = __DIR__ . DIRECTORY_SEPARATOR . 'backups';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Post request required']);
    exit;
}

$file = $_POST['file'] ?? '';
$dbType = $_POST['db_type'] ?? '';
$mode = $_POST['mode'] ?? '';
$host = $_POST['host'] ?? '';
$port = $_POST['port'] ?? '';
$user = $_POST['user'] ?? '';
$password = $_POST['password'] ?? '';
$database = $_POST['database'] ?? '';
$containerName = $_POST['container_name'] ?? '';

$isUpload = isset($_FILES['backup_file']);

if (empty($file) && !$isUpload) {
    echo json_encode(['success' => false, 'message' => 'Backup filename or file upload is required.']);
    exit;
}

if (empty($dbType) || empty($mode) || empty($database)) {
    echo json_encode(['success' => false, 'message' => 'Required connection fields are missing.']);
    exit;
}

if ($isUpload) {
    $uploadedFile = $_FILES['backup_file'];
    if ($uploadedFile['error'] !== UPLOAD_ERR_OK) {
        echo json_encode(['success' => false, 'message' => 'Upload error code: ' . $uploadedFile['error']]);
        exit;
    }
    $ext = pathinfo($uploadedFile['name'], PATHINFO_EXTENSION);
    if (strtolower($ext) !== 'sql') {
        echo json_encode(['success' => false, 'message' => 'Only .sql files are allowed.']);
        exit;
    }
    $filepath = $uploadedFile['tmp_name'];
    $file = $uploadedFile['name'];
} else {
    // Sanitize and check backup file
    $file = basename($file);
    $filepath = $backupDir . DIRECTORY_SEPARATOR . $file;

    if (!file_exists($filepath) || !is_file($filepath) || pathinfo($filepath, PATHINFO_EXTENSION) !== 'sql') {
        echo json_encode(['success' => false, 'message' => 'Invalid backup file path or file does not exist.']);
        exit;
    }
}

// Set default ports if empty
if (empty($port)) {
    $port = ($dbType === 'mysql') ? '3306' : '5432';
}
if (empty($host)) {
    $host = '127.0.0.1';
}

// Resolve localhost for Docker Tool mode
$execHost = $host;
if ($mode === 'docker_tool' && ($host === 'localhost' || $host === '127.0.0.1')) {
    $execHost = 'host.docker.internal';
}

$cmd = "";
$env = [];

// Construct command
if ($dbType === 'mysql') {
    if ($mode === 'local') {
        $cmd = sprintf('mysql --host=%s --port=%s --user=%s %s',
            escapeshellarg($host),
            escapeshellarg($port),
            escapeshellarg($user),
            escapeshellarg($database)
        );
        $env['MYSQL_PWD'] = $password;
    } elseif ($mode === 'docker_exec') {
        if (empty($containerName)) {
            echo json_encode(['success' => false, 'message' => 'Container name is required for Docker Exec mode.']);
            exit;
        }
        $cmd = sprintf('docker exec -e MYSQL_PWD=%s -i %s mysql -u %s %s',
            escapeshellarg($password),
            escapeshellarg($containerName),
            escapeshellarg($user),
            escapeshellarg($database)
        );
    } elseif ($mode === 'docker_tool') {
        $cmd = sprintf('docker run --rm -i -e MYSQL_PWD=%s mysql:8.0 mysql -h %s -P %s -u %s %s',
            escapeshellarg($password),
            escapeshellarg($execHost),
            escapeshellarg($port),
            escapeshellarg($user),
            escapeshellarg($database)
        );
    }
} elseif ($dbType === 'postgres') {
    if ($mode === 'local') {
        $cmd = sprintf('psql -h %s -p %s -U %s -d %s',
            escapeshellarg($host),
            escapeshellarg($port),
            escapeshellarg($user),
            escapeshellarg($database)
        );
        $env['PGPASSWORD'] = $password;
    } elseif ($mode === 'docker_exec') {
        if (empty($containerName)) {
            echo json_encode(['success' => false, 'message' => 'Container name is required for Docker Exec mode.']);
            exit;
        }
        $cmd = sprintf('docker exec -e PGPASSWORD=%s -i %s psql -U %s -d %s',
            escapeshellarg($password),
            escapeshellarg($containerName),
            escapeshellarg($user),
            escapeshellarg($database)
        );
    } elseif ($mode === 'docker_tool') {
        $cmd = sprintf('docker run --rm -i -e PGPASSWORD=%s postgres:15-alpine psql -h %s -p %s -U %s -d %s',
            escapeshellarg($password),
            escapeshellarg($execHost),
            escapeshellarg($port),
            escapeshellarg($user),
            escapeshellarg($database)
        );
    }
}

if (empty($cmd)) {
    echo json_encode(['success' => false, 'message' => 'Unsupported configuration or mode.']);
    exit;
}

// Execute the restoration by piping the file in as stdin (0)
$descriptorspec = [
    0 => ["file", $filepath, "r"], // Feed backup file as STDIN
    1 => ["pipe", "w"], // stdout
    2 => ["pipe", "w"]  // stderr
];

$processEnv = array_merge(getenv(), $env);
$process = proc_open($cmd, $descriptorspec, $pipes, null, $processEnv);

if (is_resource($process)) {
    $stdout = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    
    $return_value = proc_close($process);

    if ($return_value === 0) {
        echo json_encode([
            'success' => true,
            'message' => "Database restored successfully from: {$file}"
        ]);
    } else {
        $errorMessage = !empty($stderr) ? trim($stderr) : "Process exited with status code: {$return_value}";
        echo json_encode([
            'success' => false,
            'message' => "Restoration failed. Error: {$errorMessage}"
        ]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Failed to initialize restoration process.']);
}
