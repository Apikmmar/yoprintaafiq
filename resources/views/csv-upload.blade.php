<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CSV Upload System</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <style>
        body { font-family: Arial, sans-serif; max-width: 1200px; margin: 0 auto; padding: 20px; }
        .upload-section { background: #f8f9fa; padding: 20px; border-radius: 8px; margin-bottom: 30px; }
        .upload-btn { background: #007bff; color: white; padding: 10px 20px; border: none; border-radius: 4px; cursor: pointer; }
        .upload-btn:hover { background: #0056b3; }
        .file-input { margin: 10px 0; }
        .uploads-table { width: 100%; border-collapse: collapse; }
        .uploads-table th, .uploads-table td { padding: 12px; text-align: left; border-bottom: 1px solid #ddd; }
        .uploads-table th { background-color: #f8f9fa; }
        .sortable { cursor: pointer; user-select: none; }
        .sortable:hover { background-color: #e9ecef; }
        .sort-arrow { font-size: 12px; margin-left: 5px; color: #6c757d; }
        .sort-asc .sort-arrow { color: #007bff; }
        .sort-desc .sort-arrow { color: #007bff; }
        .status { padding: 4px 8px; border-radius: 4px; font-size: 12px; }
        .status.pending { background: #fff3cd; color: #856404; }
        .status.processing { background: #d1ecf1; color: #0c5460; }
        .status.completed { background: #d4edda; color: #155724; }
        .status.failed { background: #f8d7da; color: #721c24; }
        .progress { margin-top: 5px; }
    </style>
</head>
<body>
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
        <h1>CSV Upload System</h1>
        <div>
            <span>Welcome, {{ auth()->user()->name }}</span>
            <a href="/logout" style="margin-left: 15px; color: #007bff; text-decoration: none;">Logout</a>
        </div>
    </div>
    
    <div class="upload-section">
        <h2>Upload CSV File</h2>
        <form id="uploadForm" enctype="multipart/form-data">
            <div class="file-input">
                <input type="file" id="csvFile" name="csv_file" accept=".csv,.txt" required>
            </div>
            <button type="submit" class="upload-btn">Upload File</button>
        </form>
        <div id="uploadMessage"></div>
    </div>

    <div class="uploads-section">
        <h2>Recent Uploads</h2>
        <table class="uploads-table">
            <thead>
                <tr>
                    <th class="sortable" data-sort="created_at">Upload Time <span class="sort-arrow">↕</span></th>
                    <th class="sortable" data-sort="original_filename">File Name <span class="sort-arrow">↕</span></th>
                    <th class="sortable" data-sort="status">Status <span class="sort-arrow">↕</span></th>
                </tr>
            </thead>
            <tbody id="uploadsTable">
                @foreach($uploads as $upload)
                <tr data-id="{{ $upload->id }}">
                    <td>{{ $upload->created_at->format('Y-m-d H:i:s') }}</td>
                    <td>{{ $upload->original_filename }}</td>
                    <td><span class="status {{ $upload->status }}">{{ ucfirst($upload->status) }}</span></td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <script>
        document.getElementById('uploadForm').addEventListener('submit', async function(e) {
            e.preventDefault();
            
            const fileInput = document.getElementById('csvFile');
            const uploadBtn = document.querySelector('.upload-btn');
            const messageDiv = document.getElementById('uploadMessage');
            
            if (!fileInput.files[0]) {
                messageDiv.innerHTML = '<p style="color: red;">Please select a file</p>';
                return;
            }
            
            uploadBtn.disabled = true;
            uploadBtn.textContent = 'Uploading...';
            messageDiv.innerHTML = '';
            
            const formData = new FormData();
            formData.append('csv_file', fileInput.files[0]);
            
            try {
                const response = await fetch('/upload', {
                    method: 'POST',
                    body: formData,
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                    }
                });
                
                const result = await response.json();
                
                if (result.success) {
                    messageDiv.innerHTML = '<p style="color: green;">' + result.message + '</p>';
                    fileInput.value = '';
                    setTimeout(refreshUploads, 1000);
                } else {
                    let errorMsg = result.message || 'Upload failed';
                    if (result.errors) {
                        errorMsg += ': ' + Object.values(result.errors).flat().join(', ');
                    }
                    messageDiv.innerHTML = '<p style="color: red;">' + errorMsg + '</p>';
                }
            } catch (error) {
                messageDiv.innerHTML = '<p style="color: red;">Network error. Please try again.</p>';
            } finally {
                uploadBtn.disabled = false;
                uploadBtn.textContent = 'Upload File';
            }
        });

        async function refreshUploads() {
            try {
                const response = await fetch('/status');
                if (!response.ok) throw new Error('Failed to fetch');
                
                const result = await response.json();
                uploadsData = result.data || result;
                
                sortAndDisplayUploads();
            } catch (error) {
                console.error('Error refreshing uploads:', error);
            }
        }

        let sortColumn = 'created_at';
        let sortDirection = 'desc';
        let uploadsData = [];

        // Sort functionality
        document.querySelectorAll('.sortable').forEach(header => {
            header.addEventListener('click', function() {
                const column = this.getAttribute('data-sort');
                
                if (sortColumn === column) {
                    sortDirection = sortDirection === 'asc' ? 'desc' : 'asc';
                } else {
                    sortColumn = column;
                    sortDirection = 'asc';
                }
                
                // Update sort indicators
                document.querySelectorAll('.sortable').forEach(h => {
                    h.classList.remove('sort-asc', 'sort-desc');
                });
                this.classList.add('sort-' + sortDirection);
                
                sortAndDisplayUploads();
            });
        });

        function sortAndDisplayUploads() {
            const tbody = document.getElementById('uploadsTable');
            
            if (uploadsData.length === 0) {
                tbody.innerHTML = '<tr><td colspan="3" style="text-align: center; color: #666;">No uploads yet</td></tr>';
                return;
            }
            
            const sorted = [...uploadsData].sort((a, b) => {
                let aVal = a[sortColumn];
                let bVal = b[sortColumn];
                
                if (sortColumn === 'created_at') {
                    aVal = new Date(aVal);
                    bVal = new Date(bVal);
                }
                
                if (aVal < bVal) return sortDirection === 'asc' ? -1 : 1;
                if (aVal > bVal) return sortDirection === 'asc' ? 1 : -1;
                return 0;
            });
            
            tbody.innerHTML = '';
            sorted.forEach(upload => {
                const row = document.createElement('tr');
                row.setAttribute('data-id', upload.id);
                
                let statusHtml = `<span class="status ${upload.status}">${upload.status.charAt(0).toUpperCase() + upload.status.slice(1)}</span>`;
                if (upload.status === 'failed' && upload.error_message) {
                    statusHtml += `<br><small style="color: #721c24;">${upload.error_message}</small>`;
                }
                
                row.innerHTML = `
                    <td>${new Date(upload.created_at).toLocaleString()}</td>
                    <td>${upload.original_filename}</td>
                    <td>${statusHtml}</td>
                `;
                
                tbody.appendChild(row);
            });
        }

        // Refresh every 3 seconds
        setInterval(refreshUploads, 3000);
    </script>
</body>
</html>