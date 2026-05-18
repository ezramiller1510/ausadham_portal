<?php
// configuration settings
include "../layout/header.php";
include BASE_PATH . "/Connection.php";

// establish connection
$conn = new Connection();
$c = $conn->make_connection();

// Get current patient user info
$user_id = $_SESSION['user_id'];

// Define upload directory
$upload_dir = BASE_PATH . "/uploads/patient_files/";
if (!file_exists($upload_dir)) {
    mkdir($upload_dir, 0755, true);
}

// Success/Error messages
$successMessage = "";
$errorMessage = "";

// UPLOAD FILE
if (isset($_POST['uploadFile'])) {
    $file_title = trim($_POST['file_title']);
    
    // Validate title
    if (empty($file_title)) {
        $errorMessage = "Please provide a title for the file.";
    } elseif (strlen($file_title) > 100) {
        $errorMessage = "Title cannot exceed 100 characters.";
    } elseif (!isset($_FILES['file_upload']) || $_FILES['file_upload']['error'] == UPLOAD_ERR_NO_FILE) {
        $errorMessage = "Please select a file to upload.";
    } else {
        $file = $_FILES['file_upload'];
        
        // Check for upload errors
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $errorMessage = "File upload error. Please try again.";
        } else {
            // Get file info
            $original_filename = basename($file['name']);
            $file_size = $file['size'];
            $file_tmp = $file['tmp_name'];
            
            // Get mime type
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime_type = finfo_file($finfo, $file_tmp);
            finfo_close($finfo);

            // Scan file content for potentially malicious scripts
            $file_content = file_get_contents($file_tmp);
            if (preg_match('/<\?php|<\?=|<script/i', $file_content)) {
                $errorMessage = "File contains prohibited code and cannot be uploaded.";
                unlink($file_tmp); // Clean up
            } else {
                // Validate file size (max 10MB)
                if ($file_size > 10 * 1024 * 1024) {
                    $errorMessage = "File size cannot exceed 10MB.";
                } else {
                    // Allowed mime types
                    $allowed_types = [
                        'application/pdf',
                        'image/jpeg',
                        'image/jpg',
                        'image/png',
                        'application/msword',
                        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                        'application/vnd.ms-excel',
                        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                        'text/plain',
                        'text/csv'
                    ];
                    
                    if (!in_array($mime_type, $allowed_types)) {
                        $errorMessage = "Invalid file type. Allowed types: PDF, Images (JPG, PNG), Word, Excel, Text, CSV.";
                    } else {
                        // Generate unique filename
                        $file_extension = pathinfo($original_filename, PATHINFO_EXTENSION);
                        $unique_filename = uniqid('file_') . '_' . time() . '.' . $file_extension;
                        $file_path = $upload_dir . $unique_filename;
                        
                        // Move uploaded file
                        if (move_uploaded_file($file_tmp, $file_path)) {
                            // Store relative path (remove BASE_PATH)
                            $relative_path = str_replace(BASE_PATH . "/", "", $file_path);
                            
                            // Insert into database
                            $stmt = $c->prepare("INSERT INTO patient_files (patient_id, file_title, original_filename, file_path, file_size, mime_type, upload_date) VALUES (?, ?, ?, ?, ?, ?, NOW())");
                            $stmt->bind_param("isssis", $user_id, $file_title, $original_filename, $relative_path, $file_size, $mime_type);
                            
                            if ($stmt->execute()) {
                                $successMessage = "File '$file_title' uploaded successfully!";
                            } else {
                                $errorMessage = "Database error: " . $stmt->error;
                                unlink($file_path); // Remove file if DB insert fails
                            }
                            $stmt->close();
                        } else {
                            $errorMessage = "Failed to save file. Please try again.";
                        }
                    }
                }
            }
        }
    }
}

// DELETE FILE
if (isset($_POST['deleteFile'])) {
    $file_id = intval($_POST['deleteFile']);
    
    // Get file info
    $stmt = $c->prepare("SELECT file_title, file_path FROM patient_files WHERE file_id = ? AND patient_id = ?");
    $stmt->bind_param("ii", $file_id, $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($row = $result->fetch_assoc()) {
        $file_title = $row['file_title'];
        $file_path = BASE_PATH . "/" . $row['file_path'];
        
        // Delete from database
        $stmt_delete = $c->prepare("DELETE FROM patient_files WHERE file_id = ? AND patient_id = ?");
        $stmt_delete->bind_param("ii", $file_id, $user_id);
        
        if ($stmt_delete->execute()) {
            // Delete physical file
            if (file_exists($file_path)) {
                unlink($file_path);
            }
            $successMessage = "File '$file_title' deleted successfully!";
        } else {
            $errorMessage = "Error deleting file: " . $stmt_delete->error;
        }
        $stmt_delete->close();
    }
    $stmt->close();
}

// FETCH ALL FILES for current patient
$sql_files = "SELECT file_id, file_title, original_filename, file_path, file_size, mime_type, upload_date 
              FROM patient_files 
              WHERE patient_id = ? 
              ORDER BY upload_date DESC";
$stmt = $c->prepare($sql_files);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$fetch_files = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons+Sharp" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
    <title>My Files - WellNest</title>
    <style>
        body { padding: 0; }
        .card { margin: 0 auto; margin-top: 3%; }
        .file-card {
            border: 1px solid #dee2e6;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 15px;
            transition: box-shadow 0.2s;
        }
        .file-card:hover {
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        .file-icon {
            font-size: 2.5rem;
            color: #0d6efd;
        }
        .file-info {
            flex-grow: 1;
            margin-left: 15px;
        }
        .file-title {
            font-weight: 600;
            color: #212529;
            margin-bottom: 5px;
        }
        .file-meta {
            font-size: 0.85rem;
            color: #6c757d;
        }
        .no-files {
            text-align: center;
            padding: 40px;
            color: #6c757d;
        }
        .upload-section {
            background-color: #f8f9fa;
            padding: 10px 20px;
            border-radius: 8px;
        }

        .action-buttons {
            display: flex;
            gap: 10px;
            justify-content: center;
        }

        .action-buttons form {
            margin: 0;
        }

        .btn {
            min-width: 120px;              /* forces equal width */
            height: 38px;                  /* forces equal height */
            padding: 0 16px;               /* consistent padding */
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 14px;
            font-weight: 500;
            display: inline-flex;
            align-items: center;
            justify-content: center;       /* center text & icon */
            gap: 6px;
            transition: all 0.2s ease;
            text-decoration: none;
            box-sizing: border-box;
        }

        .btn .material-icons {
            font-size: 18px;
        }

        /* Hide "no results" message by default */
        #noResultsMessage {
            display: none;
            text-align: center;
            padding: 40px;
            color: #6c757d;
        }

        /* Class to hide file cards when they don't match search */
        .file-card.hidden {
            display: none !important;
            visibility: hidden !important;
            height: 0 !important;
            opacity: 0 !important;
            overflow: hidden !important;
            margin: 0 !important;
            padding: 0 !important;
        }
    </style>
</head>

<body>
    <?php if ($successMessage): ?>
        <div class="alert alert-success alert-dismissible fade show m-3" role="alert">
            <?= $successMessage ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if ($errorMessage): ?>
        <div class="alert alert-danger alert-dismissible fade show m-3" role="alert">
            <?= $errorMessage ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="card col-md-10 mb-4 mt-4">
        <div class="container col-md-12">
            <div class="sticky-header d-flex justify-content-between align-items-center flex-wrap gap-2 bg-white p-2 border-bottom" style="padding-left: 0px !important;">
                <h4 style="padding-left: 10px; color: black;">My Files</h4>
                <button type="button" class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#uploadFileModal">
                    <span class="material-icons-sharp" style="font-size: 1.2rem; vertical-align: middle;">upload_file</span>
                    Upload File
                </button>
            </div>

            <!-- Upload Section -->
            <div class="upload-section mt-2">
                <p class="mb-2"><strong>Quick Upload</strong></p>
                <p class="text-muted" style="font-size: 0.9rem;">
                    Upload medical records, lab results, prescriptions, or any health-related documents. </br>
                    Accepted formats: PDF, JPG, PNG, Word, Excel, Text, CSV. Max file size: 10MB.
                </p>
            </div>

            <!-- Search Bar -->
            <div class="mb-3">
                <input type="text" id="fileSearch" class="form-control" placeholder="Search files by title or filename...">
            </div>

            <!-- Files List -->
            <div id="filesContainer">
                <?php if ($fetch_files->num_rows > 0): ?>
                    <?php while ($file = $fetch_files->fetch_assoc()): ?>
                        <?php
                            // Determine file icon based on mime type
                            $icon = "description"; // default
                            if (strpos($file['mime_type'], 'image') !== false) {
                                $icon = "image";
                            } elseif ($file['mime_type'] == 'application/pdf') {
                                $icon = "picture_as_pdf";
                            } elseif (strpos($file['mime_type'], 'word') !== false) {
                                $icon = "article";
                            } elseif (strpos($file['mime_type'], 'excel') !== false || strpos($file['mime_type'], 'spreadsheet') !== false) {
                                $icon = "table_chart";
                            }
                            
                            // Format file size
                            $size_kb = round($file['file_size'] / 1024, 2);
                            $size_display = $size_kb < 1024 ? $size_kb . " KB" : round($size_kb / 1024, 2) . " MB";
                            
                            // Format date
                            $upload_date = date('M d, Y g:i A', strtotime($file['upload_date']));
                        ?>
                        <div class="file-card d-flex align-items-center" 
                             data-title="<?= htmlspecialchars(strtolower($file['file_title']), ENT_QUOTES) ?>" 
                             data-filename="<?= htmlspecialchars(strtolower($file['original_filename']), ENT_QUOTES) ?>">
                            <span class="material-icons-sharp file-icon"><?= $icon ?></span>
                            <div class="file-info">
                                <div class="file-title"><?= htmlspecialchars($file['file_title']) ?></div>
                                <div class="file-meta">
                                    <strong>Filename:</strong> <?= htmlspecialchars($file['original_filename']) ?> • 
                                    <strong>Size:</strong> <?= $size_display ?> • 
                                    <strong>Uploaded:</strong> <?= $upload_date ?>
                                </div>
                            </div>
                            <div class="d-flex gap-2">
                                <a href="downloadHandler.php?file_id=<?= $file['file_id'] ?>" 
                                   class="btn btn-primary btn-sm">
                                    <span class="material-icons-sharp" style="font-size: 1rem; vertical-align: middle;">download</span>
                                    Download
                                </a>
                                <form method="post" style="display:inline;" 
                                      onsubmit="return confirm('Are you sure you want to delete this file?\n\nThis action cannot be undone.');">
                                    <input type="hidden" name="deleteFile" value="<?= $file['file_id'] ?>">
                                    <button type="submit" class="btn btn-danger btn-sm">
                                        <span class="material-icons-sharp" style="font-size: 1rem; vertical-align: middle;">delete</span>
                                        Delete
                                    </button>
                                </form>
                            </div>
                        </div>
                    <?php endwhile; ?>
                    
                    <!-- No Results Message (hidden by default, shown when search has no matches) -->
                    <div id="noResultsMessage">
                        <span class="material-icons-sharp" style="font-size: 4rem; color: #dee2e6;">search_off</span>
                        <p class="mt-3">No files match your search.</p>
                    </div>
                <?php else: ?>
                    <div class="no-files">
                        <span class="material-icons-sharp" style="font-size: 3rem; color: #dee2e6;">folder_open</span>
                        <p class="mt-3">No files uploaded yet. Click "Upload File" to get started.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- UPLOAD FILE MODAL -->
    <div class="modal fade" id="uploadFileModal" tabindex="-1" aria-labelledby="uploadFileModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="uploadFileModalLabel">Upload New File</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="post" enctype="multipart/form-data" id="uploadForm">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label for="file_title" class="form-label">File Title <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="file_title" name="file_title" required maxlength="100">
                            <small id="titleCharCount" class="form-text text-muted">0 / 100 characters</small>
                        </div>
                        
                        <div class="mb-3">
                            <label for="file_upload" class="form-label">Select File <span class="text-danger">*</span></label>
                            <input type="file" class="form-control" id="file_upload" name="file_upload" required>
                            <small class="form-text text-muted">
                                Allowed: PDF, Images, Word, Excel, Text, CSV (Max 10MB)
                            </small>
                            <div id="filePreview" class="mt-2 text-muted" style="font-size: 0.9rem;"></div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="uploadFile" class="btn btn-success" id="uploadBtn">
                            <span class="material-icons-sharp" style="font-size: 1rem; vertical-align: middle;">upload</span>
                            Upload File
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        // Character counter for title
        const titleInput = document.getElementById('file_title');
        const titleCharCount = document.getElementById('titleCharCount');
        
        titleInput.addEventListener('input', () => {
            titleCharCount.textContent = `${titleInput.value.length} / 100 characters`;
        });

        // File preview
        const fileInput = document.getElementById('file_upload');
        const filePreview = document.getElementById('filePreview');
        
        fileInput.addEventListener('change', (e) => {
            const file = e.target.files[0];
            if (file) {
                const sizeMB = (file.size / (1024 * 1024)).toFixed(2);
                filePreview.innerHTML = `<strong>Selected:</strong> ${file.name} (${sizeMB} MB)`;
                
                // Auto-populate title if empty
                if (!titleInput.value) {
                    const nameWithoutExt = file.name.replace(/\.[^/.]+$/, "");
                    titleInput.value = nameWithoutExt;
                    titleCharCount.textContent = `${titleInput.value.length} / 100 characters`;
                }
            } else {
                filePreview.innerHTML = '';
            }
        });

        // Reset form on modal close
        document.getElementById('uploadFileModal').addEventListener('hidden.bs.modal', function () {
            document.getElementById('uploadForm').reset();
            titleCharCount.textContent = '0 / 100 characters';
            filePreview.innerHTML = '';
        });

        // File search functionality - CLASS-BASED VERSION (more reliable)
        const fileSearch = document.getElementById('fileSearch');
        const noResultsMessage = document.getElementById('noResultsMessage');
        
        fileSearch.addEventListener('input', () => {
            const filter = fileSearch.value.toLowerCase().trim();
            const fileCards = document.querySelectorAll('.file-card');
            let visibleCount = 0;
            
            console.log('Search filter:', filter); // Debug
            
            fileCards.forEach(card => {
                const title = (card.getAttribute('data-title') || '').toLowerCase();
                const filename = (card.getAttribute('data-filename') || '').toLowerCase();
                
                console.log('Checking - Title:', title, 'Filename:', filename); // Debug
                
                // If search is empty, show all
                if (filter === '') {
                    card.classList.remove('hidden');
                    visibleCount++;
                }
                // Check if either title or filename contains the search term
                else if (title.includes(filter) || filename.includes(filter)) {
                    card.classList.remove('hidden');
                    visibleCount++;
                    console.log('✓ MATCH - Showing card'); // Debug
                } else {
                    card.classList.add('hidden');
                    console.log('✗ NO MATCH - Hiding card'); // Debug
                }
            });
            
            console.log('Total visible count:', visibleCount); // Debug
            
            // Show/hide "no results" message
            if (noResultsMessage) {
                if (visibleCount === 0 && fileCards.length > 0 && filter !== '') {
                    noResultsMessage.style.display = 'block';
                } else {
                    noResultsMessage.style.display = 'none';
                }
            }
        });
    </script>
<?php include '../layout/footer.php'; ?>