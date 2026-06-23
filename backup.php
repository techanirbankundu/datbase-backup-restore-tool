<?php
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 0);

$backupDir = __DIR__ . DIRECTORY_SEPARATOR . 'backups';
if (!file_exists($backupDir)) {
    mkdir($backupDir, 0777, true);
}

$action = $_GET['action'] ?? '';

switch ($action) {
    case 'backup':
        handleBackup($backupDir);
        break;
    case 'list':
        handleList($backupDir);
        break;
    case 'download':
        handleDownload($backupDir);
        break;
    case 'delete':
        handleDelete($backupDir);
        break;
    case 'upload':
        handleUpload($backupDir);
        break;
    default:
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
        break;
}

function handleBackup($backupDir) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'message' => 'Post request required']);
        return;
    }

    $dbType = $_POST['db_type'] ?? '';
    $mode = $_POST['mode'] ?? '';
    $host = $_POST['host'] ?? '';
    $port = $_POST['port'] ?? '';
    $user = $_POST['user'] ?? '';
    $password = $_POST['password'] ?? '';
    $database = $_POST['database'] ?? '';
    $containerName = $_POST['container_name'] ?? '';

    if (empty($dbType) || empty($mode) || empty($database)) {
        echo json_encode(['success' => false, 'message' => 'Required fields are missing.']);
        return;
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

    $timestamp = date('Y-m-d_H-i-s');
    $safeDatabase = preg_replace('/[^a-zA-Z0-9_-]/', '', $database);
    $filename = "backup_{$dbType}_{$safeDatabase}_{$timestamp}.sql";
    $filepath = $backupDir . DIRECTORY_SEPARATOR . $filename;

    $cmd = "";
    $env = [];

    // Construct command
    if ($dbType === 'mysql') {
        if ($mode === 'local') {
            $cmd = sprintf('mysqldump --host=%s --port=%s --user=%s %s', 
                escapeshellarg($host), 
                escapeshellarg($port), 
                escapeshellarg($user), 
                escapeshellarg($database)
            );
            $env['MYSQL_PWD'] = $password;
        } elseif ($mode === 'docker_exec') {
            if (empty($containerName)) {
                echo json_encode(['success' => false, 'message' => 'Container name is required for Docker Exec mode.']);
                return;
            }
            $cmd = sprintf('docker exec -e MYSQL_PWD=%s -i %s mysqldump -u %s %s',
                escapeshellarg($password),
                escapeshellarg($containerName),
                escapeshellarg($user),
                escapeshellarg($database)
            );
        } elseif ($mode === 'docker_tool') {
            $cmd = sprintf('docker run --rm -e MYSQL_PWD=%s mysql:8.0 mysqldump -h %s -P %s -u %s %s',
                escapeshellarg($password),
                escapeshellarg($execHost),
                escapeshellarg($port),
                escapeshellarg($user),
                escapeshellarg($database)
            );
        }
    } elseif ($dbType === 'postgres') {
        if ($mode === 'local') {
            $cmd = sprintf('pg_dump -h %s -p %s -U %s -d %s',
                escapeshellarg($host),
                escapeshellarg($port),
                escapeshellarg($user),
                escapeshellarg($database)
            );
            $env['PGPASSWORD'] = $password;
        } elseif ($mode === 'docker_exec') {
            if (empty($containerName)) {
                echo json_encode(['success' => false, 'message' => 'Container name is required for Docker Exec mode.']);
                return;
            }
            $cmd = sprintf('docker exec -e PGPASSWORD=%s -i %s pg_dump -U %s -d %s',
                escapeshellarg($password),
                escapeshellarg($containerName),
                escapeshellarg($user),
                escapeshellarg($database)
            );
        } elseif ($mode === 'docker_tool') {
            $cmd = sprintf('docker run --rm -e PGPASSWORD=%s postgres:15-alpine pg_dump -h %s -p %s -U %s -d %s',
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
        return;
    }

    // Execute the command using proc_open to stream output to file and capture error output
    $descriptorspec = [
        0 => ["pipe", "r"], // stdin
        1 => ["file", $filepath, "w"], // stdout goes straight to file
        2 => ["pipe", "w"] // stderr
    ];

    // Merge system environment with PGPASSWORD/MYSQL_PWD
    $processEnv = array_merge(getenv(), $env);

    $process = proc_open($cmd, $descriptorspec, $pipes, null, $processEnv);

    if (is_resource($process)) {
        fclose($pipes[0]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        $return_value = proc_close($process);

        if ($return_value === 0 && file_exists($filepath) && filesize($filepath) > 0) {
            echo json_encode([
                'success' => true,
                'message' => "Backup created successfully: {$filename}",
                'file' => $filename,
                'size' => formatBytes(filesize($filepath))
            ]);
        } else {
            // Clean up empty/failed backup file
            if (file_exists($filepath)) {
                unlink($filepath);
            }
            $errorMessage = !empty($stderr) ? trim($stderr) : "Process exited with status code: {$return_value}";
            echo json_encode([
                'success' => false,
                'message' => "Backup failed. Error: {$errorMessage}"
            ]);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to initialize system process. Check server execution permissions.']);
    }
}

function handleList($backupDir) {
    $files = [];
    $dirIter = new DirectoryIterator($backupDir);
    foreach ($dirIter as $fileinfo) {
        if (!$fileinfo->isDot() && $fileinfo->isFile() && $fileinfo->getExtension() === 'sql') {
            $files[] = [
                'name' => $fileinfo->getFilename(),
                'size' => formatBytes($fileinfo->getSize()),
                'raw_size' => $fileinfo->getSize(),
                'date' => date('Y-m-d H:i:s', $fileinfo->getMTime()),
                'raw_date' => $fileinfo->getMTime()
            ];
        }
    }

    // Sort by date descending
    usort($files, function($a, $b) {
        return $b['raw_date'] - $a['raw_date'];
    });

    echo json_encode(['success' => true, 'files' => $files]);
}

function handleDownload($backupDir) {
    $file = $_GET['file'] ?? '';
    if (empty($file)) {
        header('HTTP/1.0 400 Bad Request');
        echo json_encode(['success' => false, 'message' => 'Filename required']);
        return;
    }

    // Sanitize filename to prevent directory traversal
    $file = basename($file);
    $filepath = $backupDir . DIRECTORY_SEPARATOR . $file;

    if (!file_exists($filepath) || !is_file($filepath)) {
        header('HTTP/1.0 404 Not Found');
        echo json_encode(['success' => false, 'message' => 'File not found']);
        return;
    }

    // Clear buffer to prevent headers issues
    if (ob_get_level()) {
        ob_end_clean();
    }

    header('Content-Description: File Transfer');
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $file . '"');
    header('Expires: 0');
    header('Cache-Control: must-revalidate');
    header('Pragma: public');
    header('Content-Length: ' . filesize($filepath));
    readfile($filepath);
    exit;
}

function handleDelete($backupDir) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'message' => 'Post request required']);
        return;
    }

    $file = $_POST['file'] ?? '';
    if (empty($file)) {
        echo json_encode(['success' => false, 'message' => 'Filename required']);
        return;
    }

    $file = basename($file);
    $filepath = $backupDir . DIRECTORY_SEPARATOR . $file;

    if (file_exists($filepath) && is_file($filepath)) {
        if (unlink($filepath)) {
            echo json_encode(['success' => true, 'message' => 'Backup deleted successfully.']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to delete the backup file. Check file permissions.']);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'File does not exist.']);
    }
}

function formatBytes($bytes, $precision = 2) {
    $units = array('B', 'KB', 'MB', 'GB', 'TB');
    $bytes = max($bytes, 0);
    $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
    $pow = min($pow, count($units) - 1);
    $bytes /= pow(1024, $pow);
    return round($bytes, $precision) . ' ' . $units[$pow];
}

function handleUpload($backupDir) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'message' => 'Post request required']);
        return;
    }

    if (!isset($_FILES['backup_file'])) {
        echo json_encode(['success' => false, 'message' => 'No file uploaded.']);
        return;
    }

    $file = $_FILES['backup_file'];

    if ($file['error'] !== UPLOAD_ERR_OK) {
        echo json_encode(['success' => false, 'message' => 'Upload error code: ' . $file['error']]);
        return;
    }

    // Check extension
    $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
    if (strtolower($ext) !== 'sql') {
        echo json_encode(['success' => false, 'message' => 'Only .sql files are allowed.']);
        return;
    }

    // Sanitize filename
    $base = pathinfo($file['name'], PATHINFO_FILENAME);
    $sanitizedBase = preg_replace('/[^a-zA-Z0-9_-]/', '_', $base);
    $filename = $sanitizedBase . '_' . time() . '.sql';
    $targetPath = $backupDir . DIRECTORY_SEPARATOR . $filename;

    if (move_uploaded_file($file['tmp_name'], $targetPath)) {
        echo json_encode([
            'success' => true,
            'message' => 'File uploaded successfully.',
            'file' => $filename
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to save uploaded file. Check folder permissions.']);
    }
}
