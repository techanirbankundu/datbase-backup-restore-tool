<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Database Restore Hub</title>
    <link rel="stylesheet" href="style.css">
</head>
<body class="restore-active">
    <div class="container">
        <header>
            <h1>Database Restore Hub</h1>
            <p>Upload and restore database dumps directly into PostgreSQL or MySQL</p>
        </header>

        <nav style="display: flex; justify-content: center; gap: 1.5rem; margin-bottom: 2.5rem; border-bottom: 1px solid var(--border-color); padding-bottom: 1rem;">
            <a href="index.php" style="color: var(--text-secondary); text-decoration: none; font-weight: 500; font-size: 1.1rem; padding-bottom: 0.5rem; transition: color 0.2s;" onmouseover="this.style.color='var(--text-primary)'" onmouseout="this.style.color='var(--text-secondary)'">Backup Database</a>
            <a href="restore_page.php" style="color: var(--accent-postgres); text-decoration: none; font-weight: 600; font-size: 1.1rem; border-bottom: 2px solid var(--accent-postgres); padding-bottom: 0.5rem;">Restore Database</a>
        </nav>

        <div class="dashboard-grid">
            <!-- Connection Panel -->
            <section class="card">
                <h2>
                    <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                    </svg>
                    Target Database Connection
                </h2>
                
                <form id="config-form">
                    <!-- Profile Management -->
                    <div class="form-group" style="border-bottom: 1px solid var(--border-color); padding-bottom: 1rem; margin-bottom: 1rem;">
                        <label for="profile-select">Connection Profile</label>
                        <div style="display: flex; gap: 0.5rem; align-items: center;">
                            <select id="profile-select" style="flex: 1;">
                                <option value="">-- Select or Create Profile --</option>
                            </select>
                            <button type="button" class="btn-icon" id="btn-save-profile" title="Save current settings as profile" style="width: 42px; height: 42px;">
                                <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v6m3-3H9m12 0a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                            </button>
                            <button type="button" class="btn-icon delete" id="btn-delete-profile" title="Delete current profile" style="width: 42px; height: 42px;">
                                <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                </svg>
                            </button>
                        </div>
                    </div>

                    <!-- Database Type Selector -->
                    <div class="db-type-selector">
                        <label class="db-type-option">
                            <input type="radio" name="db_type" value="mysql" id="db-mysql" checked>
                            <div class="db-type-card">
                                MySQL
                            </div>
                        </label>
                        <label class="db-type-option">
                            <input type="radio" name="db_type" value="postgres" id="db-postgres">
                            <div class="db-type-card">
                                PostgreSQL
                            </div>
                        </label>
                    </div>

                    <!-- Connection settings -->
                    <div class="form-group">
                        <label for="mode">Restore Execution Mode</label>
                        <select id="mode" name="mode">
                            <option value="local">Local CLI Utility (mysql / psql)</option>
                            <option value="docker_exec">Docker Exec (Restore to running container)</option>
                            <option value="docker_tool">Docker Tool (Temporary container tool)</option>
                        </select>
                    </div>

                    <!-- Container Name (Shown if docker_exec) -->
                    <div class="form-group" id="container-name-group" style="display: none;">
                        <label for="container_name">Docker Container Name</label>
                        <input type="text" id="container_name" name="container_name" placeholder="e.g. mysql-prod">
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="host">Database Host</label>
                            <input type="text" id="host" name="host" placeholder="127.0.0.1" required>
                        </div>
                        <div class="form-group">
                            <label for="port">Port</label>
                            <input type="text" id="port" name="port" placeholder="3306" required>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="user">Username</label>
                            <input type="text" id="user" name="user" placeholder="root" required>
                        </div>
                        <div class="form-group">
                            <label for="password">Password</label>
                            <input type="password" id="password" name="password" placeholder="••••••••">
                        </div>
                    </div>

                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="database">Database Name</label>
                        <input type="text" id="database" name="database" placeholder="e.g. shop_db" required>
                    </div>
                </form>
            </section>

            <!-- Upload and Restore Panel -->
            <div style="display: flex; flex-direction: column; gap: 2rem;">
                <section class="card">
                    <h2>
                        <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5m-13.5-9L12 3m0 0l4.5 4.5M12 3v13.5" />
                        </svg>
                        Upload and Import
                    </h2>
                    
                    <div style="margin-bottom: 1.5rem;">
                        <label>Select Backup File (.sql)</label>
                        <input type="file" id="restore-file-input" accept=".sql" required style="cursor: pointer; padding: 0.5rem 0.5rem; background: transparent; border: 1px dashed var(--border-color); border-radius: 8px; width: 100%;">
                    </div>

                    <button type="button" class="btn btn-primary" id="btn-direct-restore">
                        <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 15L3 9m0 0l6-6M3 9h12a6 6 0 010 12h-3" />
                        </svg>
                        Upload & Restore Database
                    </button>
                </section>
            </div>
        </div>

        <section class="console-panel">
            <div class="console-title">Restoration Console Logs</div>
            <div id="console-logs">
                <div class="console-line">Ready to restore databases from direct uploads.</div>
            </div>
        </section>
    </div>

    <script src="app.js"></script>
</body>
</html>
