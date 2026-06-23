document.addEventListener('DOMContentLoaded', () => {
    const configForm = document.getElementById('config-form');
    const dbTypeInputs = document.querySelectorAll('input[name="db_type"]');
    const modeSelect = document.getElementById('mode');
    const containerGroup = document.getElementById('container-name-group');
    const profileSelect = document.getElementById('profile-select');
    const btnSaveProfile = document.getElementById('btn-save-profile');
    const btnDeleteProfile = document.getElementById('btn-delete-profile');

    // Page-specific elements
    const backupList = document.getElementById('backup-list');
    const btnDirectRestore = document.getElementById('btn-direct-restore');
    const restoreFileInput = document.getElementById('restore-file-input');
    
    // Load saved profiles and last used config
    loadProfiles();
    loadLastConfig();

    // Toggle theme & default ports based on selected DB Type
    dbTypeInputs.forEach(input => {
        input.addEventListener('change', (e) => {
            const val = e.target.value;
            updateThemeAndDefaults(val);
        });
    });

    // Toggle container name group visibility based on mode
    if (modeSelect) {
        modeSelect.addEventListener('change', () => {
            toggleContainerInput();
        });
    }

    // Handle Profile select change
    if (profileSelect) {
        profileSelect.addEventListener('change', () => {
            const profileName = profileSelect.value;
            if (profileName) {
                applyProfile(profileName);
            }
        });
    }

    // Handle Profile Save
    if (btnSaveProfile) {
        btnSaveProfile.addEventListener('click', () => {
            const name = prompt('Enter a name for this connection profile:');
            if (name && name.trim()) {
                saveProfile(name.trim());
            }
        });
    }

    // Handle Profile Delete
    if (btnDeleteProfile) {
        btnDeleteProfile.addEventListener('click', () => {
            const profileName = profileSelect.value;
            if (!profileName) {
                showToast('Please select a profile to delete first.', 'error');
                return;
            }
            if (confirm(`Are you sure you want to delete the profile "${profileName}"?`)) {
                deleteProfile(profileName);
            }
        });
    }

    // Initial state setup
    const checkedDb = document.querySelector('input[name="db_type"]:checked');
    const initialDbType = checkedDb ? checkedDb.value : 'mysql';
    updateThemeAndDefaults(initialDbType);
    toggleContainerInput();
    
    // Page Bootstrapping
    if (backupList) {
        // We are on Backup page (index.php)
        fetchBackups();
        if (configForm) {
            configForm.addEventListener('submit', (e) => {
                e.preventDefault();
                saveLastConfig();
                runBackup();
            });
        }
    } else if (btnDirectRestore) {
        // We are on Direct Restore page (restore_page.php)
        btnDirectRestore.addEventListener('click', () => {
            if (configForm && configForm.reportValidity()) {
                saveLastConfig();
                runDirectRestore();
            }
        });
    }
});

function updateThemeAndDefaults(dbType) {
    const portInput = document.getElementById('port');
    if (!portInput) return;
    
    if (dbType === 'postgres') {
        document.body.classList.add('pg-theme');
        if (portInput.value === '3306' || portInput.value === '') {
            portInput.value = '5432';
        }
    } else {
        document.body.classList.remove('pg-theme');
        if (portInput.value === '5432' || portInput.value === '') {
            portInput.value = '3306';
        }
    }
}

function toggleContainerInput() {
    const modeSelect = document.getElementById('mode');
    const containerGroup = document.getElementById('container-name-group');
    if (!modeSelect || !containerGroup) return;

    if (modeSelect.value === 'docker_exec') {
        containerGroup.style.display = 'block';
        document.getElementById('container_name').setAttribute('required', 'true');
    } else {
        containerGroup.style.display = 'none';
        document.getElementById('container_name').removeAttribute('required');
    }
}

// PROFILE LOGIC
function loadProfiles() {
    const profileSelect = document.getElementById('profile-select');
    if (!profileSelect) return;

    const profilesStr = localStorage.getItem('db_backup_profiles');
    let profiles = {};
    
    if (profilesStr) {
        try {
            profiles = JSON.parse(profilesStr);
        } catch(e) {
            console.error('Error loading profiles', e);
        }
    }

    profileSelect.innerHTML = '<option value="">-- Select or Create Profile --</option>';
    
    Object.keys(profiles).sort().forEach(name => {
        const option = document.createElement('option');
        option.value = name;
        option.textContent = name;
        profileSelect.appendChild(option);
    });
}

function saveProfile(name) {
    const profilesStr = localStorage.getItem('db_backup_profiles');
    let profiles = {};
    if (profilesStr) {
        try { profiles = JSON.parse(profilesStr); } catch(e) {}
    }

    const dbType = document.querySelector('input[name="db_type"]:checked').value;
    const mode = document.getElementById('mode').value;
    const host = document.getElementById('host').value;
    const port = document.getElementById('port').value;
    const user = document.getElementById('user').value;
    const password = document.getElementById('password').value;
    const database = document.getElementById('database').value;
    const containerName = document.getElementById('container_name').value;

    profiles[name] = { dbType, mode, host, port, user, password, database, containerName };
    localStorage.setItem('db_backup_profiles', JSON.stringify(profiles));
    
    loadProfiles();
    document.getElementById('profile-select').value = name;
    showToast(`Profile "${name}" saved successfully!`, 'success');
}

function deleteProfile(name) {
    const profilesStr = localStorage.getItem('db_backup_profiles');
    if (!profilesStr) return;

    let profiles = {};
    try { profiles = JSON.parse(profilesStr); } catch(e) {}

    if (profiles[name]) {
        delete profiles[name];
        localStorage.setItem('db_backup_profiles', JSON.stringify(profiles));
        loadProfiles();
        showToast(`Profile "${name}" deleted.`, 'success');
    }
}

function applyProfile(name) {
    const profilesStr = localStorage.getItem('db_backup_profiles');
    if (!profilesStr) return;

    try {
        const profiles = JSON.parse(profilesStr);
        const config = profiles[name];
        if (!config) return;

        if (config.dbType) {
            document.querySelector(`input[name="db_type"][value="${config.dbType}"]`).checked = true;
            updateThemeAndDefaults(config.dbType);
        }
        if (config.mode) document.getElementById('mode').value = config.mode;
        if (config.host) document.getElementById('host').value = config.host;
        if (config.port) document.getElementById('port').value = config.port;
        if (config.user) document.getElementById('user').value = config.user;
        if (config.password !== undefined) document.getElementById('password').value = config.password;
        if (config.database) document.getElementById('database').value = config.database;
        if (config.containerName !== undefined) document.getElementById('container_name').value = config.containerName;
        
        toggleContainerInput();
        showToast(`Loaded profile "${name}"`, 'success');
    } catch(e) {
        console.error('Error applying profile', e);
    }
}

// LAST CONFIG MEMORY
function saveLastConfig() {
    const dbTypeNode = document.querySelector('input[name="db_type"]:checked');
    if (!dbTypeNode) return;

    const dbType = dbTypeNode.value;
    const mode = document.getElementById('mode').value;
    const host = document.getElementById('host').value;
    const port = document.getElementById('port').value;
    const user = document.getElementById('user').value;
    const containerName = document.getElementById('container_name').value;
    const database = document.getElementById('database').value;

    const config = { dbType, mode, host, port, user, containerName, database };
    localStorage.setItem('db_backup_last_config', JSON.stringify(config));
}

function loadLastConfig() {
    const configStr = localStorage.getItem('db_backup_last_config');
    if (!configStr) return;

    try {
        const config = JSON.parse(configStr);
        if (config.dbType && document.querySelector(`input[name="db_type"][value="${config.dbType}"]`)) {
            document.querySelector(`input[name="db_type"][value="${config.dbType}"]`).checked = true;
        }
        if (config.mode && document.getElementById('mode')) document.getElementById('mode').value = config.mode;
        if (config.host && document.getElementById('host')) document.getElementById('host').value = config.host;
        if (config.port && document.getElementById('port')) document.getElementById('port').value = config.port;
        if (config.user && document.getElementById('user')) document.getElementById('user').value = config.user;
        if (config.database && document.getElementById('database')) document.getElementById('database').value = config.database;
        if (config.containerName && document.getElementById('container_name')) document.getElementById('container_name').value = config.containerName;
    } catch (e) {
        console.error('Failed to parse last config', e);
    }
}

// BACKUP SUBMISSION
function runBackup() {
    const form = document.getElementById('config-form');
    const btn = document.getElementById('btn-submit');
    const formData = new FormData(form);
    
    btn.disabled = true;
    const originalText = btn.innerHTML;
    btn.innerHTML = `<span class="spinner"></span> Executing Backup...`;
    
    addConsoleLog(`[${new Date().toLocaleTimeString()}] Starting backup execution...`);

    fetch('backup.php?action=backup', {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        btn.disabled = false;
        btn.innerHTML = originalText;

        if (data.success) {
            showToast(data.message, 'success');
            addConsoleLog(`[${new Date().toLocaleTimeString()}] SUCCESS: ${data.message} (${data.size})`, 'success');
            fetchBackups();
        } else {
            showToast(data.message, 'error');
            addConsoleLog(`[${new Date().toLocaleTimeString()}] ERROR: ${data.message}`, 'error');
        }
    })
    .catch(err => {
        btn.disabled = false;
        btn.innerHTML = originalText;
        showToast('Network error during backup execution.', 'error');
        addConsoleLog(`[${new Date().toLocaleTimeString()}] EXCEPTION: ${err.message}`, 'error');
    });
}

// DIRECT UPLOAD & RESTORE SUBMISSION
function runDirectRestore() {
    const form = document.getElementById('config-form');
    const restoreFileInput = document.getElementById('restore-file-input');
    const btnDirectRestore = document.getElementById('btn-direct-restore');
    const dbName = document.getElementById('database').value || 'configured database';

    if (!restoreFileInput.files || restoreFileInput.files.length === 0) {
        showToast('Please select a .sql file to restore.', 'error');
        return;
    }

    const file = restoreFileInput.files[0];
    if (!confirm(`WARNING: Are you sure you want to upload "${file.name}" and restore it into the "${dbName}" database? This will overwrite existing data!`)) {
        return;
    }

    btnDirectRestore.disabled = true;
    const originalText = btnDirectRestore.innerHTML;
    btnDirectRestore.innerHTML = `<span class="spinner"></span> Uploading & Restoring...`;
    
    addConsoleLog(`[${new Date().toLocaleTimeString()}] Starting upload & direct restore of "${file.name}" (${formatBytes(file.size)})...`);
    showToast('Uploading and importing SQL file...', 'success');

    const formData = new FormData(form);
    formData.append('backup_file', file);

    fetch('restore.php', {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        btnDirectRestore.disabled = false;
        btnDirectRestore.innerHTML = originalText;
        restoreFileInput.value = ''; // Reset file input

        if (data.success) {
            showToast(data.message, 'success');
            addConsoleLog(`[${new Date().toLocaleTimeString()}] SUCCESS: ${data.message}`, 'success');
        } else {
            showToast(data.message, 'error');
            addConsoleLog(`[${new Date().toLocaleTimeString()}] ERROR: ${data.message}`, 'error');
        }
    })
    .catch(err => {
        btnDirectRestore.disabled = false;
        btnDirectRestore.innerHTML = originalText;
        restoreFileInput.value = '';
        showToast('Network error during direct restoration.', 'error');
        addConsoleLog(`[${new Date().toLocaleTimeString()}] EXCEPTION: ${err.message}`, 'error');
    });
}

function fetchBackups() {
    const backupList = document.getElementById('backup-list');
    if (!backupList) return;

    backupList.innerHTML = `<div style="text-align: center; padding: 2rem;"><span class="spinner" style="margin: 0 auto; display: block; border-color: rgba(255,255,255,0.1); border-top-color: var(--accent-mysql);"></span></div>`;

    fetch('backup.php?action=list')
    .then(res => res.json())
    .then(data => {
        if (!data.success || !data.files || data.files.length === 0) {
            backupList.innerHTML = `
                <div class="empty-state">
                    <svg width="48" height="48" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M20.25 7.5l-.625 10.632a2.25 2.25 0 01-2.247 2.118H6.622a2.25 2.25 0 01-2.247-2.118L3.75 7.5m8.25-3v13.5m0-13.5L9 7.5m3-3l3 3M3.75 7.5h16.5M9 16.5h6" />
                    </svg>
                    <p>No backups generated yet.</p>
                </div>
            `;
            return;
        }

        backupList.innerHTML = '';
        data.files.forEach(file => {
            const item = document.createElement('div');
            item.className = 'backup-item';
            item.innerHTML = `
                <div class="backup-info">
                    <div class="backup-name">${escapeHtml(file.name)}</div>
                    <div class="backup-meta">
                        <span>Size: ${file.size}</span>
                        <span>Date: ${file.date}</span>
                    </div>
                </div>
                <div class="backup-actions">
                    <button class="btn-icon restore" onclick="restoreBackup('${escapeHtml(file.name)}')" title="Restore Database" style="color: var(--success); border-color: rgba(16, 185, 129, 0.2);">
                        <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 15L3 9m0 0l6-6M3 9h12a6 6 0 010 12h-3" />
                        </svg>
                    </button>
                    <button class="btn-icon download" onclick="downloadBackup('${escapeHtml(file.name)}')" title="Download Backup">
                        <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3" />
                        </svg>
                    </button>
                    <button class="btn-icon delete" onclick="deleteBackup('${escapeHtml(file.name)}')" title="Delete Backup">
                        <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" />
                        </svg>
                    </button>
                </div>
            `;
            backupList.appendChild(item);
        });
    });
}

// INLINE CALLS FOR HISTORY LIST
window.downloadBackup = function(filename) {
    window.location.href = `backup.php?action=download&file=${encodeURIComponent(filename)}`;
};

window.deleteBackup = function(filename) {
    if (!confirm(`Are you sure you want to delete the backup "${filename}"?`)) {
        return;
    }

    const formData = new FormData();
    formData.append('file', filename);

    fetch('backup.php?action=delete', {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            showToast(data.message, 'success');
            fetchBackups();
        } else {
            showToast(data.message, 'error');
        }
    })
    .catch(() => {
        showToast('Error communicating with the server.', 'error');
    });
};

window.restoreBackup = function(filename) {
    const configForm = document.getElementById('config-form');
    if (!configForm || !configForm.reportValidity()) {
        showToast('Please complete the database credentials form first.', 'error');
        return;
    }

    const dbName = document.getElementById('database').value || 'configured database';
    if (!confirm(`WARNING: Are you sure you want to restore "${filename}" into the "${dbName}" database? This will overwrite existing tables!`)) {
        return;
    }

    const btnSubmit = document.getElementById('btn-submit');
    if (btnSubmit) btnSubmit.disabled = true;
    
    addConsoleLog(`[${new Date().toLocaleTimeString()}] Restoring database from file "${filename}"...`);
    showToast('Starting database restoration...', 'success');

    const formData = new FormData(configForm);
    formData.append('file', filename);

    fetch('restore.php', {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        if (btnSubmit) btnSubmit.disabled = false;
        if (data.success) {
            showToast(data.message, 'success');
            addConsoleLog(`[${new Date().toLocaleTimeString()}] SUCCESS: ${data.message}`, 'success');
        } else {
            showToast(data.message, 'error');
            addConsoleLog(`[${new Date().toLocaleTimeString()}] ERROR: ${data.message}`, 'error');
        }
    })
    .catch(err => {
        if (btnSubmit) btnSubmit.disabled = false;
        showToast('Network error during database restoration.', 'error');
        addConsoleLog(`[${new Date().toLocaleTimeString()}] EXCEPTION: ${err.message}`, 'error');
    });
};

function addConsoleLog(text, type = '') {
    const consoleLogs = document.getElementById('console-logs');
    if (!consoleLogs) return;

    const line = document.createElement('div');
    line.className = `console-line ${type}`;
    line.textContent = text;
    consoleLogs.appendChild(line);
    consoleLogs.scrollTop = consoleLogs.scrollHeight;
}

function showToast(message, type = 'success') {
    let container = document.getElementById('toast-container');
    if (!container) {
        container = document.createElement('div');
        container.id = 'toast-container';
        document.body.appendChild(container);
    }

    const toast = document.createElement('div');
    toast.className = `toast ${type}`;
    toast.innerHTML = `
        <span>${escapeHtml(message)}</span>
        <span style="cursor:pointer; opacity: 0.6;" onclick="this.parentElement.remove()">✕</span>
    `;

    container.appendChild(toast);

    setTimeout(() => {
        toast.remove();
    }, 5000);
}

function escapeHtml(str) {
    return str.replace(/&/g, "&amp;")
              .replace(/</g, "&lt;")
              .replace(/>/g, "&gt;")
              .replace(/"/g, "&quot;")
              .replace(/'/g, "&#039;");
}

function formatBytes(bytes, precision = 2) {
    const units = ['B', 'KB', 'MB', 'GB', 'TB'];
    bytes = Math.max(bytes, 0);
    let pow = Math.floor((bytes ? Math.log(bytes) : 0) / Math.log(1024));
    pow = Math.min(pow, units.length - 1);
    bytes /= Math.pow(1024, pow);
    return Math.round(bytes * Math.pow(10, precision)) / Math.pow(10, precision) + ' ' + units[pow];
}
