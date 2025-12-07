<?php
// install.php - Complete Installation Wizard

define('ROOT_PATH', dirname(__FILE__));
define('INSTALL_MODE', true);

session_start();
ob_start();

// Check if already installed
if (file_exists(ROOT_PATH . '/config/installed.lock')) {
    header('Location: index.php');
    exit;
}

$step = $_GET['step'] ?? 1;
$errors = [];
$success = false;

// Handle POST requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $step = (int) $_POST['step'];
    
    switch ($step) {
        case 1:
            // Check requirements
            $requirements = checkRequirements();
            if (empty($requirements['errors'])) {
                $step = 2;
            } else {
                $errors = $requirements['errors'];
            }
            break;
            
        case 2:
            // Database configuration
            $dbConfig = $_POST;
            $result = testDatabaseConnection($dbConfig);
            if ($result['success']) {
                $_SESSION['db_config'] = $dbConfig;
                $step = 3;
            } else {
                $errors[] = $result['message'];
            }
            break;
            
        case 3:
            // Create database structure
            $result = installDatabase($_SESSION['db_config']);
            if ($result['success']) {
                $step = 4;
            } else {
                $errors[] = $result['message'];
            }
            break;
            
        case 4:
            // Create admin account
            $adminData = $_POST;
            $result = createAdminAccount($adminData, $_SESSION['db_config']);
            if ($result['success']) {
                // Save configuration
                saveConfiguration($_SESSION['db_config'], $adminData);
                
                // Create installed lock
                file_put_contents(ROOT_PATH . '/config/installed.lock', date('Y-m-d H:i:s'));
                
                // Set app key
                generateAppKey();
                
                $success = true;
                $step = 5;
            } else {
                $errors[] = $result['message'];
            }
            break;
    }
}

function checkRequirements() {
    $requirements = [
        'PHP Version >= 7.4' => version_compare(PHP_VERSION, '7.4.0', '>='),
        'PDO Extension' => extension_loaded('pdo'),
        'PDO MySQL Driver' => extension_loaded('pdo_mysql'),
        'GD Library' => extension_loaded('gd'),
        'Fileinfo Extension' => extension_loaded('fileinfo'),
        'JSON Extension' => extension_loaded('json'),
        'MBString Extension' => extension_loaded('mbstring'),
        'OpenSSL Extension' => extension_loaded('openssl'),
        'Curl Extension' => extension_loaded('curl'),
        'Zip Extension' => extension_loaded('zip'),
        'Memory Limit >= 128M' => (intval(ini_get('memory_limit')) >= 128),
        'Upload Max Filesize >= 10M' => (intval(ini_get('upload_max_filesize')) >= 10),
        'Post Max Size >= 10M' => (intval(ini_get('post_max_size')) >= 10),
        'storage/ directory writable' => is_writable(ROOT_PATH . '/storage'),
        'config/ directory writable' => is_writable(ROOT_PATH . '/config'),
    ];
    
    $errors = [];
    foreach ($requirements as $req => $status) {
        if (!$status) {
            $errors[] = $req . ' failed';
        }
    }
    
    return [
        'requirements' => $requirements,
        'errors' => $errors
    ];
}

function testDatabaseConnection($config) {
    try {
        $dsn = "mysql:host={$config['db_host']};port={$config['db_port']};charset=utf8mb4";
        $pdo = new PDO($dsn, $config['db_user'], $config['db_password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        
        // Try to create database if not exists
        $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$config['db_name']}` 
                    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        
        return ['success' => true];
    } catch (PDOException $e) {
        return [
            'success' => false,
            'message' => 'Database connection failed: ' . $e->getMessage()
        ];
    }
}

function installDatabase($config) {
    try {
        $dsn = "mysql:host={$config['db_host']};port={$config['db_port']};dbname={$config['db_name']};charset=utf8mb4";
        $pdo = new PDO($dsn, $config['db_user'], $config['db_password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        
        // Read SQL file
        $sql = file_get_contents(ROOT_PATH . '/database.sql');
        
        // Split by semicolon (considering triggers)
        $queries = array_filter(array_map('trim', 
            preg_split('/;(?=(?:[^\']*\'[^\']*\')*[^\']*$)/', $sql)
        ));
        
        // Execute each query
        foreach ($queries as $query) {
            if (!empty($query)) {
                $pdo->exec($query);
            }
        }
        
        return ['success' => true];
    } catch (PDOException $e) {
        return [
            'success' => false,
            'message' => 'Database installation failed: ' . $e->getMessage()
        ];
    }
}

function createAdminAccount($data, $dbConfig) {
    try {
        $dsn = "mysql:host={$dbConfig['db_host']};port={$dbConfig['db_port']};dbname={$dbConfig['db_name']};charset=utf8mb4";
        $pdo = new PDO($dsn, $dbConfig['db_user'], $dbConfig['db_password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        
        // Hash password
        $passwordHash = password_hash($data['admin_password'], PASSWORD_BCRYPT);
        
        // Update admin user
        $stmt = $pdo->prepare("UPDATE users SET 
            username = ?, 
            email = ?, 
            password_hash = ?, 
            full_name = ?,
            email_verified = 1
            WHERE id = 1");
        
        $stmt->execute([
            $data['admin_username'],
            $data['admin_email'],
            $passwordHash,
            $data['admin_name']
        ]);
        
        return ['success' => true];
    } catch (PDOException $e) {
        return [
            'success' => false,
            'message' => 'Admin creation failed: ' . $e->getMessage()
        ];
    }
}

function saveConfiguration($dbConfig, $adminData) {
    $configTemplate = file_get_contents(ROOT_PATH . '/.env.example');
    
    $replacements = [
        'DB_HOST=' . $dbConfig['db_host'],
        'DB_PORT=' . $dbConfig['db_port'],
        'DB_DATABASE=' . $dbConfig['db_name'],
        'DB_USERNAME=' . $dbConfig['db_user'],
        'DB_PASSWORD=' . $dbConfig['db_password'],
        'APP_URL=' . (isset($_SERVER['HTTPS']) ? 'https://' : 'http://') . $_SERVER['HTTP_HOST'],
    ];
    
    foreach ($replacements as $replacement) {
        $configTemplate = preg_replace('/^.*=.*$/m', $replacement, $configTemplate, 1);
    }
    
    file_put_contents(ROOT_PATH . '/.env', $configTemplate);
}

function generateAppKey() {
    $key = 'base64:' . base64_encode(random_bytes(32));
    $env = file_get_contents(ROOT_PATH . '/.env');
    $env = preg_replace('/^APP_KEY=.*$/m', 'APP_KEY=' . $key, $env);
    file_put_contents(ROOT_PATH . '/.env', $env);
}

// HTML Template
?>
<!DOCTYPE html>
<html lang="en"
      data-theme="light">

  <head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">
    <title>Diary App v2.0 - Installation Wizard</title>
    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
    :root {
      --primary: #4361ee;
      --primary-dark: #3a56d4;
      --bg-primary: #ffffff;
      --bg-secondary: #f8f9fa;
      --text-primary: #212529;
      --text-secondary: #6c757d;
      --border-color: #dee2e6;
    }

    * {
      margin: 0;
      padding: 0;
      box-sizing: border-box;
    }

    body {
      font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
      background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 20px;
    }

    .installer {
      background: var(--bg-primary);
      border-radius: 16px;
      box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
      width: 100%;
      max-width: 800px;
      overflow: hidden;
      animation: slideIn 0.5s ease;
    }

    @keyframes slideIn {
      from {
        opacity: 0;
        transform: translateY(20px);
      }

      to {
        opacity: 1;
        transform: translateY(0);
      }
    }

    .header {
      background: linear-gradient(to right, var(--primary), var(--primary-dark));
      color: white;
      padding: 40px;
      text-align: center;
      position: relative;
      overflow: hidden;
    }

    .header::before {
      content: '';
      position: absolute;
      top: -50%;
      right: -50%;
      width: 200%;
      height: 200%;
      background: radial-gradient(circle, rgba(255, 255, 255, 0.1) 1px, transparent 1px);
      background-size: 30px 30px;
      animation: moveBackground 20s linear infinite;
    }

    @keyframes moveBackground {
      0% {
        transform: rotate(0deg);
      }

      100% {
        transform: rotate(360deg);
      }
    }

    .header h1 {
      font-size: 2.5rem;
      margin-bottom: 10px;
      position: relative;
      z-index: 1;
    }

    .header p {
      font-size: 1.1rem;
      opacity: 0.9;
      position: relative;
      z-index: 1;
    }

    .steps {
      display: flex;
      background: var(--bg-secondary);
      padding: 20px;
      position: relative;
    }

    .step {
      flex: 1;
      text-align: center;
      padding: 15px;
      font-weight: 500;
      color: var(--text-secondary);
      position: relative;
      z-index: 1;
    }

    .step.active {
      color: var(--primary);
      font-weight: 600;
    }

    .step.completed {
      color: #10b981;
    }

    .step::before {
      content: '';
      position: absolute;
      top: 50%;
      left: 0;
      right: 0;
      height: 2px;
      background: var(--border-color);
      z-index: 0;
    }

    .step:first-child::before {
      left: 50%;
    }

    .step:last-child::before {
      right: 50%;
    }

    .content {
      padding: 40px;
    }

    .form-group {
      margin-bottom: 25px;
    }

    .form-label {
      display: block;
      margin-bottom: 8px;
      color: var(--text-primary);
      font-weight: 500;
    }

    .form-control {
      width: 100%;
      padding: 12px 16px;
      border: 2px solid var(--border-color);
      border-radius: 8px;
      font-size: 16px;
      transition: all 0.3s ease;
    }

    .form-control:focus {
      outline: none;
      border-color: var(--primary);
      box-shadow: 0 0 0 3px rgba(67, 97, 238, 0.15);
    }

    .btn {
      display: inline-flex;
      align-items: center;
      gap: 10px;
      padding: 14px 28px;
      background: var(--primary);
      color: white;
      border: none;
      border-radius: 8px;
      font-size: 16px;
      font-weight: 500;
      cursor: pointer;
      transition: all 0.3s ease;
      text-decoration: none;
    }

    .btn:hover {
      background: var(--primary-dark);
      transform: translateY(-2px);
      box-shadow: 0 10px 20px rgba(67, 97, 238, 0.2);
    }

    .btn-secondary {
      background: var(--bg-secondary);
      color: var(--text-primary);
      border: 2px solid var(--border-color);
    }

    .btn-secondary:hover {
      background: var(--bg-primary);
      border-color: var(--text-secondary);
    }

    .alert {
      padding: 15px 20px;
      border-radius: 8px;
      margin-bottom: 20px;
      display: flex;
      align-items: center;
      gap: 12px;
    }

    .alert-error {
      background: #fee2e2;
      border: 1px solid #ef4444;
      color: #dc2626;
    }

    .alert-success {
      background: #d1fae5;
      border: 1px solid #10b981;
      color: #047857;
    }

    .requirements {
      background: var(--bg-secondary);
      border-radius: 8px;
      padding: 20px;
      margin: 20px 0;
    }

    .requirement {
      display: flex;
      align-items: center;
      justify-content: space-between;
      padding: 10px 0;
      border-bottom: 1px solid var(--border-color);
    }

    .requirement:last-child {
      border-bottom: none;
    }

    .requirement.pass .status {
      color: #10b981;
    }

    .requirement.fail .status {
      color: #ef4444;
    }

    .success-screen {
      text-align: center;
      padding: 40px 0;
    }

    .success-icon {
      font-size: 80px;
      color: #10b981;
      margin-bottom: 20px;
      animation: bounce 1s ease infinite;
    }

    @keyframes bounce {

      0%,
      100% {
        transform: translateY(0);
      }

      50% {
        transform: translateY(-10px);
      }
    }

    .actions {
      display: flex;
      gap: 15px;
      margin-top: 30px;
      justify-content: center;
    }

    .loading {
      display: inline-block;
      width: 20px;
      height: 20px;
      border: 3px solid var(--border-color);
      border-top-color: var(--primary);
      border-radius: 50%;
      animation: spin 1s linear infinite;
    }

    @keyframes spin {
      to {
        transform: rotate(360deg);
      }
    }

    @media (max-width: 768px) {
      .installer {
        max-width: 100%;
      }

      .content {
        padding: 20px;
      }

      .header {
        padding: 30px 20px;
      }

      .header h1 {
        font-size: 2rem;
      }
    }
    </style>
  </head>

  <body>
    <div class="installer">
      <div class="header">
        <h1><i class="fas fa-book"></i> Diary App v2.0</h1>
        <p>Complete Installation Wizard</p>
      </div>

      <div class="steps">
        <div class="step <?= $step >= 1 ? 'completed' : '' ?> <?= $step == 1 ? 'active' : '' ?>">
          1. Requirements
        </div>
        <div class="step <?= $step >= 2 ? 'completed' : '' ?> <?= $step == 2 ? 'active' : '' ?>">
          2. Database
        </div>
        <div class="step <?= $step >= 3 ? 'completed' : '' ?> <?= $step == 3 ? 'active' : '' ?>">
          3. Structure
        </div>
        <div class="step <?= $step >= 4 ? 'completed' : '' ?> <?= $step == 4 ? 'active' : '' ?>">
          4. Admin
        </div>
        <div class="step <?= $step >= 5 ? 'completed' : '' ?> <?= $step == 5 ? 'active' : '' ?>">
          5. Complete
        </div>
      </div>

      <div class="content">
        <?php if (!empty($errors)): ?>
        <div class="alert alert-error">
          <i class="fas fa-exclamation-circle"></i>
          <div>
            <strong>Errors occurred:</strong>
            <?php foreach ($errors as $error): ?>
            <div><?= htmlspecialchars($error) ?></div>
            <?php endforeach; ?>
          </div>
        </div>
        <?php endif; ?>

        <?php if ($success): ?>
        <div class="success-screen">
          <div class="success-icon">
            <i class="fas fa-check-circle"></i>
          </div>
          <h2>Installation Complete!</h2>
          <p style="color: var(--text-secondary); margin: 20px 0;">
            Your Diary App v2.0 has been successfully installed.
          </p>

          <div
               style="background: var(--bg-secondary); padding: 20px; border-radius: 8px; text-align: left; margin: 20px 0;">
            <h4 style="margin-bottom: 10px;"><i class="fas fa-shield-alt"></i> Security Note</h4>
            <p style="margin-bottom: 10px; font-size: 14px;">
              For security reasons, please:
            </p>
            <ul style="padding-left: 20px; font-size: 14px; color: var(--text-secondary);">
              <li>Delete or rename the <code>install.php</code> file</li>
              <li>Change the default admin password</li>
              <li>Configure SSL/HTTPS for production</li>
              <li>Set up regular backups</li>
            </ul>
          </div>

          <div class="actions">
            <a href="../index.php"
               class="btn">
              <i class="fas fa-home"></i> Go to Homepage
            </a>
            <a href="../index.php?url=login"
               class="btn btn-secondary">
              <i class="fas fa-sign-in-alt"></i> Go to Login
            </a>
          </div>
        </div>
        <?php else: ?>
        <form method="POST"
              id="installForm">
          <input type="hidden"
                 name="step"
                 value="<?= $step ?>">

          <?php if ($step == 1): ?>
          <h2 style="margin-bottom: 20px;">Server Requirements</h2>
          <p style="color: var(--text-secondary); margin-bottom: 20px;">
            Please ensure your server meets the following requirements:
          </p>

          <div class="requirements">
            <?php
                            $requirements = checkRequirements();
                            foreach ($requirements['requirements'] as $req => $status):
                            ?>
            <div class="requirement <?= $status ? 'pass' : 'fail' ?>">
              <span><?= htmlspecialchars($req) ?></span>
              <span class="status">
                <?= $status ? '<i class="fas fa-check"></i> Pass' : '<i class="fas fa-times"></i> Fail' ?>
              </span>
            </div>
            <?php endforeach; ?>
          </div>

          <?php if (empty($requirements['errors'])): ?>
          <div style="text-align: center; margin-top: 30px;">
            <button type="submit"
                    class="btn">
              <i class="fas fa-arrow-right"></i> Continue to Database Setup
            </button>
          </div>
          <?php else: ?>
          <div class="alert alert-error">
            <i class="fas fa-exclamation-triangle"></i>
            Please fix the failed requirements before proceeding.
          </div>
          <?php endif; ?>

          <?php elseif ($step == 2): ?>
          <h2 style="margin-bottom: 20px;">Database Configuration</h2>
          <p style="color: var(--text-secondary); margin-bottom: 30px;">
            Enter your database connection details:
          </p>

          <div class="form-group">
            <label class="form-label">Database Host</label>
            <input type="text"
                   name="db_host"
                   class="form-control"
                   value="localhost"
                   required>
          </div>

          <div class="form-group">
            <label class="form-label">Database Port</label>
            <input type="text"
                   name="db_port"
                   class="form-control"
                   value="3306"
                   required>
          </div>

          <div class="form-group">
            <label class="form-label">Database Name</label>
            <input type="text"
                   name="db_name"
                   class="form-control"
                   value="diary_app"
                   required>
          </div>

          <div class="form-group">
            <label class="form-label">Database Username</label>
            <input type="text"
                   name="db_user"
                   class="form-control"
                   value="root"
                   required>
          </div>

          <div class="form-group">
            <label class="form-label">Database Password</label>
            <input type="password"
                   name="db_password"
                   class="form-control">
          </div>

          <div style="text-align: center; margin-top: 40px;">
            <button type="submit"
                    class="btn"
                    id="testDbBtn">
              <i class="fas fa-database"></i> Test Connection & Continue
            </button>
          </div>

          <?php elseif ($step == 3): ?>
          <h2 style="margin-bottom: 20px;">Creating Database Structure</h2>
          <p style="color: var(--text-secondary); margin-bottom: 30px;">
            Installing tables and default data...
          </p>

          <div style="text-align: center; padding: 40px 0;">
            <div class="loading"
                 style="width: 40px; height: 40px; margin: 0 auto 20px;"></div>
            <p>Please wait while we set up your database...</p>
          </div>

          <script>
          setTimeout(function() {
            document.getElementById('installForm').submit();
          }, 2000);
          </script>

          <?php elseif ($step == 4): ?>
          <h2 style="margin-bottom: 20px;">Create Admin Account</h2>
          <p style="color: var(--text-secondary); margin-bottom: 30px;">
            Create your administrator account:
          </p>

          <div class="form-group">
            <label class="form-label">Admin Username</label>
            <input type="text"
                   name="admin_username"
                   class="form-control"
                   value="admin"
                   required>
          </div>

          <div class="form-group">
            <label class="form-label">Admin Email</label>
            <input type="email"
                   name="admin_email"
                   class="form-control"
                   required>
          </div>

          <div class="form-group">
            <label class="form-label">Admin Full Name</label>
            <input type="text"
                   name="admin_name"
                   class="form-control"
                   value="Administrator"
                   required>
          </div>

          <div class="form-group">
            <label class="form-label">Admin Password</label>
            <input type="password"
                   name="admin_password"
                   class="form-control"
                   minlength="8"
                   required>
            <small style="color: var(--text-secondary); display: block; margin-top: 5px;">
              Minimum 8 characters
            </small>
          </div>

          <div style="text-align: center; margin-top: 40px;">
            <button type="submit"
                    class="btn">
              <i class="fas fa-user-shield"></i> Create Admin & Finish Installation
            </button>
          </div>
          <?php endif; ?>
        </form>
        <?php endif; ?>
      </div>
    </div>

    <script>
    // Auto-test database connection
    document.getElementById('testDbBtn')?.addEventListener('click', function(e) {
      e.preventDefault();
      const btn = this;
      const originalText = btn.innerHTML;

      btn.innerHTML = '<span class="loading"></span> Testing Connection...';
      btn.disabled = true;

      setTimeout(function() {
        document.getElementById('installForm').submit();
      }, 1000);
    });
    </script>
  </body>

</html>