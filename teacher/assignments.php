<?php
// teacher/assignments.php
// Teacher can: create assignments, attach files, view student submissions, grade them

require_once __DIR__ . '/../includes/config.php';
require_teacher();
header('Location: ' . BASE_URL . '/teacher/quizzes.php');
exit;

$uid = $_SESSION['user_id'];

// Get all assignments this teacher created
$res = mysqli_query($conn, "
    SELECT a.*, sub.subject_code, sub.subject_name,
        COUNT(subm.id) AS submission_count
    FROM assignments a
    LEFT JOIN subjects sub ON sub.id = a.subject_id
    LEFT JOIN assignment_submissions subm ON subm.assignment_id = a.id
    WHERE a.teacher_id = $uid
    GROUP BY a.id
    ORDER BY a.created_at DESC
");

$assignments = [];
while ($row = mysqli_fetch_assoc($res)) {
    $assignments[] = $row;
}

// Fetch subjects for dropdown
$subj_res = mysqli_query($conn, "SELECT id, subject_code, subject_name FROM subjects WHERE teacher_id=$uid ORDER BY subject_name ASC");
$teacher_subjects = [];
while($s_row = mysqli_fetch_assoc($subj_res)){
    $teacher_subjects[] = $s_row;
}

$pageTitle   = 'Assignments';
$currentPage = 'assignments';
include __DIR__ . '/../includes/header.php';
?>
<meta name="base-url" content="<?= BASE_URL ?>">
<div class="app-layout">
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<div class="main-content">

    <!-- Top bar -->
    <div class="topbar">
        <div class="topbar-left">
            <button class="sidebar-toggle" id="sidebarToggle"><i class="bi bi-list"></i></button>
            <span class="topbar-title">Assignments</span>
        </div>
        <div class="topbar-right">
            <div class="topbar-user">
                <div class="user-avatar"><?= strtoupper(substr($_SESSION['full_name'], 0, 1)) ?></div>
                <span><?= htmlspecialchars($_SESSION['full_name']) ?></span>
            </div>
        </div>
    </div>

    <div class="page-content">
        <div class="alert alert-info py-2 small mb-3">
            <i class="bi bi-info-circle"></i>
            Assignment grade weight is set per class in <a href="<?= BASE_URL ?>/teacher/subjects.php">My Classes → Settings</a>.
            Each assignment shares the assignment category equally.
        </div>
        <div class="card-box">
            <div class="card-box-header">
                <span class="card-box-title">All Assignments</span>
                <button class="btn-primary" onclick="showCreateModal()">
                    <i class="bi bi-plus-lg"></i> New Assignment
                </button>
            </div>

            <div class="table-responsive">
                <table class="table-custom">
                    <thead>
                        <tr>
                            <th>Title</th>
                            <th>Class</th>
                            <th>Due Date</th>
                            <th>Max Score</th>
                            <th>Submissions</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($assignments)): ?>
                        <tr><td colspan="7">
                            <div class="empty-state">
                                <i class="bi bi-folder-plus"></i>
                                <p>No assignments yet. Create your first one!</p>
                            </div>
                        </td></tr>
                    <?php else: ?>
                        <?php foreach ($assignments as $a):
                            $isDueSoon = $a['due_date'] && (strtotime($a['due_date']) - time()) < 86400 * 3 && strtotime($a['due_date']) > time();
                            $isPast    = $a['due_date'] && strtotime($a['due_date']) < time();
                        ?>
                        <tr>
                            <td>
                                <div class="fw-700"><?= htmlspecialchars($a['title']) ?></div>
                                <?php if ($a['description']): ?>
                                <div class="text-muted-sm"><?= htmlspecialchars(substr($a['description'], 0, 60)) ?>...</div>
                                <?php endif; ?>
                                <?php if ($a['attachment_path']): ?>
                                <!-- Button opens the file viewer modal (no auto-download) -->
                                <button type="button" class="attach-badge"
                                    onclick="viewFile('<?= BASE_URL ?>/uploads/assignments/<?= urlencode($a['attachment_path']) ?>', '<?= htmlspecialchars(addslashes($a['attachment_path'])) ?>')">
                                    <i class="bi bi-eye"></i> View Attached File
                                </button>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (!empty($a['subject_code'])): ?>
                                <span class="badge-cat"><?= htmlspecialchars($a['subject_code']) ?></span>
                                <div class="text-muted-sm"><?= htmlspecialchars($a['subject_name'] ?? '') ?></div>
                                <?php else: ?>
                                <span class="text-muted-sm">Wrong class link</span>
                                <?php endif; ?>
                            </td>
                            <td class="<?= $isDueSoon ? 'due-soon' : ($isPast ? 'text-muted-sm' : '') ?>">
                                <?= $a['due_date'] ? date('M j, Y', strtotime($a['due_date'])) : 'No due date' ?>
                                <?= $isDueSoon ? '<br><small>Due soon!</small>' : '' ?>
                                <?= $isPast    ? '<br><small>Past due</small>'  : '' ?>
                            </td>
                            <td><?= $a['max_score'] ?> pts</td>
                            <td><span class="badge-cat"><?= $a['submission_count'] ?></span></td>
                            <td>
                                <button type="button" class="btn btn-sm <?= $a['is_active'] ? 'btn-success' : 'btn-outline-secondary' ?>"
                                    onclick="toggleAssignmentActive(<?= $a['id'] ?>, <?= $a['is_active'] ? 0 : 1 ?>)">
                                    <?= $a['is_active'] ? 'Active' : 'Hidden' ?>
                                </button>
                            </td>
                            <td>
                                <!-- View Submissions -->
                                <button class="btn-icon view" title="View Submissions"
                                    onclick="viewSubmissions(<?= $a['id'] ?>, '<?= htmlspecialchars(addslashes($a['title'])) ?>')">
                                    <i class="bi bi-people"></i>
                                </button>
                                <!-- Edit -->
                                <button class="btn-icon edit" title="Edit Assignment"
                                    onclick='showEditModal(
                                        <?= (int) $a['id'] ?>,
                                        <?= json_encode((string) ($a['title'] ?? ''), JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
                                        <?= json_encode((string) ($a['description'] ?? ''), JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
                                        <?= json_encode((string) ($a['due_date'] ?? ''), JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
                                        <?= (int) ($a['max_score'] ?? 100) ?>,
                                        <?= json_encode((string) ($a['attachment_path'] ?? ''), JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
                                        <?= (int) ($a['subject_id'] ?? 0) ?>
                                    )'>
                                    <i class="bi bi-pencil"></i>
                                </button>
                                <!-- Delete -->
                                <button class="btn-icon del" title="Delete"
                                    onclick="deleteAssignment(<?= $a['id'] ?>, '<?= htmlspecialchars(addslashes($a['title'])) ?>')">
                                    <i class="bi bi-trash3"></i>
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div><!-- /card-box -->
    </div><!-- /page-content -->
</div><!-- /main-content -->
</div><!-- /app-layout -->

<!-- ══════════════════════════════════════════
     CREATE ASSIGNMENT MODAL
══════════════════════════════════════════ -->
<div class="modal fade" id="createModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-folder-plus me-2"></i>New Assignment</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">

                <!-- Title & Subject -->
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label">Assignment Title *</label>
                        <input type="text" id="aTitle" class="form-control" placeholder="e.g. Assignment 1 - HTML Page">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Subject *</label>
                        <select class="form-select" id="aSubject" required>
                            <option value="">Select Subject...</option>
                            <?php foreach($teacher_subjects as $s): ?>
                            <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['subject_code'] . ' - ' . $s['subject_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <!-- Instructions: choose between typing or attaching a file -->
                <div class="mb-3">
                    <label class="form-label">Instructions</label>

                    <!-- Tab buttons to switch mode -->
                    <div class="instr-tabs">
                        <button type="button" class="instr-tab active" onclick="switchTab('write')">
                            <i class="bi bi-pencil"></i> Write Instructions
                        </button>
                        <button type="button" class="instr-tab" onclick="switchTab('file')">
                            <i class="bi bi-paperclip"></i> Attach a File
                        </button>
                    </div>

                    <!-- Mode 1: Type instructions -->
                    <div id="tabWrite">
                        <textarea id="aDesc" class="form-control" rows="4"
                            placeholder="Describe what students need to do..."></textarea>
                    </div>

                    <!-- Mode 2: Drag and drop a file -->
                    <div id="tabFile" style="display:none;">
                        <!-- The drop zone -->
                        <div class="drop-zone" id="dropZone"
                             ondragover="onDragOver(event)"
                             ondragleave="onDragLeave(event)"
                             ondrop="onDrop(event)"
                             onclick="document.getElementById('fileInput').click()">
                            <i class="bi bi-cloud-upload" style="font-size:36px; color:#2563eb;"></i>
                            <p style="margin:10px 0 4px; font-weight:600;">Drag &amp; drop a file here</p>
                            <p style="font-size:13px; color:#64748b;">or click to browse — any file type</p>
                            <!-- Hidden real file input -->
                            <input type="file" id="fileInput" style="display:none;"
                                   onchange="onFileSelected(this.files[0])">
                        </div>
                        <!-- Shows the chosen filename once selected -->
                        <div id="filePreview" style="display:none; margin-top:10px;" class="file-preview-box">
                            <i class="bi bi-file-earmark-check"></i>
                            <span id="fileName">No file</span>
                            <button type="button" onclick="clearFile()" style="background:none;border:none;color:#ef4444;cursor:pointer;margin-left:auto;">
                                <i class="bi bi-x-lg"></i>
                            </button>
                        </div>
                    </div>
                </div>

                <div style="display:flex; gap:16px;">
                    <div style="flex:1;">
                        <label class="form-label">Due Date</label>
                        <input type="date" id="aDue" class="form-control">
                    </div>
                    <div style="flex:1;">
                        <label class="form-label">Max Score</label>
                        <input type="number" id="aMax" class="form-control" value="100" min="1">
                    </div>
                </div>
                <p class="small text-muted mt-2 mb-0">Grade weight is set per class in <a href="<?= BASE_URL ?>/teacher/subjects.php">My Classes → Settings</a>.</p>

            </div>
            <div class="modal-footer">
                <button class="btn-outline" data-bs-dismiss="modal">Cancel</button>
                <button class="btn-primary" onclick="saveAssignment()">
                    <i class="bi bi-check-lg"></i> Create Assignment
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ══════════════════════════════════════════
     EDIT ASSIGNMENT MODAL
     Same layout as Create, but pre-filled.
     Teacher can also replace or remove the attached file.
══════════════════════════════════════════ -->
<div class="modal fade" id="editModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-pencil-square me-2"></i>Edit Assignment</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">

                <!-- Hidden: stores the assignment ID being edited -->
                <input type="hidden" id="eId">

                <!-- Title & Subject -->
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label">Assignment Title *</label>
                        <input type="text" id="eTitle" class="form-control" placeholder="e.g. Assignment 1 - HTML Page">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Subject *</label>
                        <select class="form-select" id="eSubject" required>
                            <option value="">Select Subject...</option>
                            <?php foreach($teacher_subjects as $s): ?>
                            <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['subject_code'] . ' - ' . $s['subject_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <!-- Instructions tabs (same as Create modal) -->
                <div class="mb-3">
                    <label class="form-label">Instructions</label>

                    <div class="instr-tabs">
                        <button type="button" class="instr-tab active" onclick="switchEditTab('write')">
                            <i class="bi bi-pencil"></i> Write Instructions
                        </button>
                        <button type="button" class="instr-tab" onclick="switchEditTab('file')">
                            <i class="bi bi-paperclip"></i> Attach a File
                        </button>
                    </div>

                    <!-- Mode 1: Typed instructions -->
                    <div id="eTabWrite">
                        <textarea id="eDesc" class="form-control" rows="4"
                            placeholder="Describe what students need to do..."></textarea>
                    </div>

                    <!-- Mode 2: File attach -->
                    <div id="eTabFile" style="display:none;">

                        <!-- Current file (shown only if one was previously uploaded) -->
                        <div id="eCurrentFile" style="display:none; margin-bottom:10px;" class="current-file-box">
                            <i class="bi bi-paperclip"></i>
                            <span id="eCurrentFileName">current_file.pdf</span>
                            <span style="font-size:11px; color:#64748b;"> (current)</span>
                            <button type="button" onclick="removeCurrentFile()"
                                style="background:none;border:none;color:#ef4444;cursor:pointer;margin-left:auto;"
                                title="Remove this file">
                                <i class="bi bi-trash3"></i> Remove file
                            </button>
                        </div>

                        <!-- Drop zone to upload a replacement file -->
                        <div class="drop-zone" id="eDropZone"
                             ondragover="onEDragOver(event)"
                             ondragleave="onEDragLeave(event)"
                             ondrop="onEDrop(event)"
                             onclick="document.getElementById('eFileInput').click()">
                            <i class="bi bi-cloud-upload" style="font-size:36px; color:#2563eb;"></i>
                            <p style="margin:10px 0 4px; font-weight:600;" id="eDropLabel">Drag &amp; drop a replacement file here</p>
                            <p style="font-size:13px; color:#64748b;">or click to browse — any file type</p>
                            <input type="file" id="eFileInput" style="display:none;"
                                   onchange="onEFileSelected(this.files[0])">
                        </div>

                        <!-- New file preview after selecting -->
                        <div id="eFilePreview" style="display:none; margin-top:10px;" class="file-preview-box">
                            <i class="bi bi-file-earmark-check"></i>
                            <span id="eFileName">No file</span>
                            <button type="button" onclick="clearEFile()"
                                style="background:none;border:none;color:#ef4444;cursor:pointer;margin-left:auto;">
                                <i class="bi bi-x-lg"></i>
                            </button>
                        </div>
                    </div>
                </div>

                <div style="display:flex; gap:16px;">
                    <div style="flex:1;">
                        <label class="form-label">Due Date</label>
                        <input type="date" id="eDue" class="form-control">
                    </div>
                    <div style="flex:1;">
                        <label class="form-label">Max Score</label>
                        <input type="number" id="eMax" class="form-control" min="1">
                    </div>
                </div>

            </div>
            <div class="modal-footer">
                <button class="btn-outline" data-bs-dismiss="modal">Cancel</button>
                <button class="btn-primary" onclick="saveEdit()">
                    <i class="bi bi-check-lg"></i> Save Changes
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ══════════════════════════════════════════
     VIEW SUBMISSIONS MODAL
══════════════════════════════════════════ -->
<div class="modal fade" id="submissionsModal" tabindex="-1">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title" id="submissionsTitle">Submissions</h5>
                    <p class="small text-muted mb-0" id="submissionsSubtitle"></p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="submissionsBody">
                <div class="text-center py-4"><div class="spinner-border text-primary"></div></div>
            </div>
        </div>
    </div>
</div>

<!-- Small modal to show a student's text answer -->
<div class="modal fade" id="textAnswerModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Student Answer</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p id="textAnswerContent" style="white-space:pre-wrap; font-size:14px; line-height:1.7;"></p>
            </div>
        </div>
    </div>
</div>

<!-- File Viewer Modal: shows image/PDF inline, or download button for other types -->
<div class="modal fade" id="fileViewerModal" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="fileViewerTitle">File Preview</h5>
                <div style="margin-left:auto; display:flex; gap:8px; align-items:center;">
                    <!-- Download button always available -->
                    <a id="fileViewerDownload" href="#" download class="btn-outline" style="font-size:13px; padding:6px 14px;">
                        <i class="bi bi-download"></i> Download
                    </a>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
            </div>
            <div class="modal-body" id="fileViewerBody" style="min-height:400px; display:flex; align-items:center; justify-content:center; padding:0;">
                <!-- Content injected by viewFile() -->
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>

<style>
/* ── Tab switcher for instructions ── */
.instr-tabs {
    display: flex;
    gap: 8px;
    margin-bottom: 10px;
}
.instr-tab {
    padding: 7px 16px;
    border: 2px solid #e2e8f0;
    border-radius: 8px;
    background: #fff;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    color: #64748b;
    transition: all .2s;
    display: flex; align-items: center; gap: 6px;
}
.instr-tab.active {
    border-color: #2563eb;
    background: #eff6ff;
    color: #2563eb;
}

/* ── Drag and drop zone ── */
.drop-zone {
    border: 2px dashed #cbd5e1;
    border-radius: 12px;
    padding: 32px 20px;
    text-align: center;
    cursor: pointer;
    transition: all .2s;
    background: #f8fafc;
}
.drop-zone.dragover {
    border-color: #2563eb;
    background: #eff6ff;
}
.drop-zone:hover {
    border-color: #94a3b8;
}

/* ── File preview row after selecting ── */
.file-preview-box {
    display: flex;
    align-items: center;
    gap: 10px;
    background: #f0fdf4;
    border: 1px solid #bbf7d0;
    border-radius: 8px;
    padding: 10px 14px;
    font-size: 14px;
    font-weight: 600;
    color: #166534;
}

/* ── Small paperclip badge on assignment row ── */
.attach-badge {
    display: inline-flex; align-items: center; gap: 4px;
    font-size: 12px; color: #7c3aed;
    background: #f3e8ff; border-radius: 5px;
    padding: 2px 8px; margin-top: 4px;
    text-decoration: none;
}
.attach-badge:hover { background: #e9d5ff; }
/* ── File viewer modal body ── */
#fileViewerBody iframe {
    width: 100%;
    height: 70vh;
    border: none;
    display: block;
}
#fileViewerBody img {
    max-width: 100%;
    max-height: 70vh;
    object-fit: contain;
    display: block;
    margin: auto;
    padding: 16px;
}
.viewer-unsupported {
    text-align: center;
    padding: 48px 24px;
    color: #64748b;
}
.viewer-unsupported .bi { font-size: 52px; opacity: .4; display: block; margin-bottom: 16px; }
.viewer-unsupported p   { font-size: 15px; margin-bottom: 20px; }

/* ── Student submission cards ── */
.sub-cards { display: flex; flex-direction: column; gap: 16px; padding: 20px; }

/* Each student gets one card */
.sub-card {
    border: 1.5px solid #e2e8f0;
    border-radius: 14px;
    overflow: hidden;
    background: #fff;
    box-shadow: 0 1px 4px rgba(0,0,0,.05);
}

/* Card top: avatar + name + status */
.sub-card-header {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 14px 18px;
    background: #f8fafc;
    border-bottom: 1px solid #e2e8f0;
}
.sub-avatar {
    width: 38px; height: 38px;
    border-radius: 50%;
    background: #2563eb;
    color: #fff;
    display: flex; align-items: center; justify-content: center;
    font-size: 15px; font-weight: 700;
    flex-shrink: 0;
}
.sub-name { font-size: 15px; font-weight: 700; color: #1e293b; }
.sub-meta { font-size: 12px; color: #94a3b8; margin-top: 2px; }

/* Card body: shows the student's answer */
.sub-card-body { padding: 16px 18px; }

/* Label above each answer section (e.g. "Written Answer") */
.sub-answer-label {
    font-size: 11px; font-weight: 700; color: #7c3aed;
    text-transform: uppercase; letter-spacing: .5px;
    margin-bottom: 8px; display: flex; align-items: center; gap: 5px;
}

/* Text answer box */
.sub-text-answer {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 12px 16px;
    font-size: 14px; line-height: 1.75;
    color: #334155;
    white-space: pre-wrap;   /* keeps line breaks */
    word-break: break-word;
}

/* "Read more" / "Read less" button inside the text box */
.sub-toggle {
    display: inline-flex; align-items: center; gap: 4px;
    margin-top: 8px;
    background: none; border: none; cursor: pointer;
    font-size: 12px; font-weight: 600; color: #2563eb;
    padding: 0;
}
.sub-toggle:hover { text-decoration: underline; }

/* File row: icon + filename + view/download buttons */
.sub-file-row {
    display: flex; align-items: center; gap: 10px;
    background: #f0fdf4; border: 1px solid #bbf7d0;
    border-radius: 10px; padding: 10px 14px;
    flex-wrap: wrap;
}
.sub-filename {
    font-size: 13px; font-weight: 600; color: #166534;
    flex: 1; word-break: break-all;
}

/* Link row */
.sub-link-row {
    background: #eff6ff; border: 1px solid #bfdbfe;
    border-radius: 10px; padding: 10px 14px;
}
.sub-link {
    font-size: 13px; font-weight: 600; color: #2563eb;
    text-decoration: none; word-break: break-all;
    display: flex; align-items: center; gap: 6px;
}
.sub-link:hover { text-decoration: underline; }

/* "No submission yet" placeholder */
.sub-no-answer {
    font-size: 13px; color: #94a3b8;
    display: flex; align-items: center; gap: 6px;
    padding: 10px 0;
}

/* Card footer: score input + remarks + save button */
.sub-card-footer {
    padding: 12px 18px;
    border-top: 1px solid #e2e8f0;
    background: #fafafa;
}
.sub-grade-row {
    display: flex; align-items: center; gap: 8px; flex-wrap: wrap;
}

/* ── Current file box shown in Edit modal ── */
.current-file-box {
    display: flex;
    align-items: center;
    gap: 8px;
    background: #fef9c3;
    border: 1px solid #fde68a;
    border-radius: 8px;
    padding: 10px 14px;
    font-size: 13px;
    font-weight: 600;
    color: #92400e;
}
</style>

<script>
const BASE = '<?= BASE_URL ?>';

// ── Open the file viewer modal ──
// url      = full URL to the file
// filename = original file name (used to detect type + set download link)
function viewFile(url, filename) {
    var ext = String(filename || '').split('.').pop().toLowerCase();
    var safeUrl = escHtml(url);
    var safeFile = escHtml(filename);
    var safeExt = escHtml(ext);

    // Set the title and the download link
    document.getElementById('fileViewerTitle').textContent = filename;
    document.getElementById('fileViewerDownload').href = url;

    var body = document.getElementById('fileViewerBody');

    // Decide how to display based on file extension
    if (['jpg','jpeg','png','gif','bmp','webp'].includes(ext)) {
        // Images: show with an <img> tag
        body.innerHTML = '<img src="' + safeUrl + '" alt="' + safeFile + '">';

    } else if (ext === 'pdf') {
        // PDFs: embed with an <iframe>
        body.innerHTML = '<iframe src="' + safeUrl + '" title="' + safeFile + '"></iframe>';

    } else {
        // Other types (docx, zip, pptx, etc.) — can't preview in browser
        body.innerHTML =
            '<div class="viewer-unsupported">'
            + '<i class="bi bi-file-earmark-x"></i>'
            + '<p>Preview is not available for this file type (<b>.' + safeExt + '</b>).</p>'
            + '<a href="' + safeUrl + '" download class="btn-primary" style="display:inline-flex;">'
            + '<i class="bi bi-download"></i>&nbsp; Download File</a>'
            + '</div>';
    }

    new bootstrap.Modal(document.getElementById('fileViewerModal')).show();
}

// ── Open the create modal ──
function showCreateModal() {
    document.getElementById('aTitle').value = '';
    document.getElementById('aSubject').value = '';
    document.getElementById('aDesc').value  = '';
    document.getElementById('aDue').value   = '';
    document.getElementById('aMax').value   = '100';
    clearFile();
    switchTab('write');
    new bootstrap.Modal(document.getElementById('createModal')).show();
}

// ── Switch between Write and File tab ──
function switchTab(tab) {
    var tabs = document.querySelectorAll('.instr-tab');
    tabs[0].classList.toggle('active', tab === 'write');
    tabs[1].classList.toggle('active', tab === 'file');
    document.getElementById('tabWrite').style.display = tab === 'write' ? '' : 'none';
    document.getElementById('tabFile').style.display  = tab === 'file'  ? '' : 'none';
}

// ── Drag over: highlight the zone ──
function onDragOver(e) {
    e.preventDefault(); // needed to allow dropping
    document.getElementById('dropZone').classList.add('dragover');
}

// ── Drag leave: remove highlight ──
function onDragLeave(e) {
    document.getElementById('dropZone').classList.remove('dragover');
}

// ── Drop: get the file from the drag event ──
function onDrop(e) {
    e.preventDefault();
    document.getElementById('dropZone').classList.remove('dragover');
    var file = e.dataTransfer.files[0]; // first dropped file
    if (file) onFileSelected(file);
}

// ── Called when a file is chosen (via drop or browse) ──
function onFileSelected(file) {
    if (!file) return;

    // Show the filename below the drop zone
    document.getElementById('fileName').textContent = file.name + ' (' + (file.size / 1024).toFixed(1) + ' KB)';
    document.getElementById('filePreview').style.display = 'flex';

    // Also copy the file into a DataTransfer so we can access it later in FormData
    var dt = new DataTransfer();
    dt.items.add(file);
    document.getElementById('fileInput').files = dt.files;
}

// ── Clear file selection ──
function clearFile() {
    document.getElementById('fileInput').value = '';
    document.getElementById('filePreview').style.display = 'none';
    document.getElementById('fileName').textContent = '';
}

// ── Save the new assignment ──
function saveAssignment() {
    var title = document.getElementById('aTitle').value.trim();
    if (!title) { Swal.fire({ icon: 'warning', title: 'Required', text: 'Please enter a title.' }); return; }

    // Use FormData (handles both text fields AND file uploads)
    var fd = new FormData();
    fd.append('action',      'create');
    fd.append('title',       title);
    fd.append('subject_id',  document.getElementById('aSubject').value);
    fd.append('description', document.getElementById('aDesc').value);
    fd.append('due_date',    document.getElementById('aDue').value);
    fd.append('max_score',   document.getElementById('aMax').value);

    // If a file was selected in the file tab, include it
    var fileInput = document.getElementById('fileInput');
    if (fileInput.files.length > 0) {
        fd.append('attachment', fileInput.files[0]);
    }

    fetch(BASE + '/ajax/assignment.php', { method: 'POST', body: fd })
    .then(parseJsonResponse)
    .then(function(res) {
        if (res.success) {
            const subjectId = document.getElementById('aSubject')?.value;
            bootstrap.Modal.getInstance(document.getElementById('createModal')).hide();
            const reload = () => location.reload();
            if (typeof checkSubjectWeights === 'function' && subjectId) {
                checkSubjectWeights(subjectId).then(reload);
            } else {
                reload();
            }
        } else {
            Swal.fire({ icon: 'error', title: 'Error', text: res.message || 'Error saving assignment.' });
        }
    })
    .catch(() => Swal.fire({ icon: 'error', title: 'Error', text: 'Server connection failed.' }));
}

// ── Load + show submissions for one assignment ──
function viewSubmissions(id, title) {
    document.getElementById('submissionsTitle').textContent = 'Submissions — ' + title;
    document.getElementById('submissionsSubtitle').textContent = '';
    document.getElementById('submissionsBody').innerHTML =
        '<div class="text-center py-4"><div class="spinner-border text-primary"></div></div>';
    new bootstrap.Modal(document.getElementById('submissionsModal')).show();

    fetch(BASE + '/ajax/assignment.php?action=submissions&id=' + id)
    .then(parseJsonResponse)
    .then(function(res) {
        if (!res.success) {
            document.getElementById('submissionsBody').innerHTML =
                '<p style="color:red;">' + escHtml(res.message || 'Failed to load submissions.') + '</p>';
            return;
        }

        if (res.subject_code) {
            document.getElementById('submissionsSubtitle').textContent =
                'Class roster: ' + res.subject_code + ' — ' + (res.subject_name || '') +
                ' (enrolled students; may differ from your Students page advisees list)';
        }

        if (res.submissions.length === 0) {
            document.getElementById('submissionsBody').innerHTML =
                '<div class="empty-state"><i class="bi bi-inbox"></i><p>No students enrolled in this class yet. Add them via <b>My Classes</b>.</p></div>';
            return;
        }

        // Build one card per student
        var html = '<div class="sub-cards">';

        res.submissions.forEach(function(s) {

            // ── Status badge ──
            var badge = '<span class="status-badge not-submitted">Not Submitted</span>';
            if (s.submission_id) {
                if (s.score === null) {
                    badge = '<span class="status-badge pending">Awaiting Grade</span>';
                } else {
                    var pct = (parseInt(s.score) / parseInt(s.max_score)) * 100;
                    badge = pct >= <?= PASS_MIN ?>
                        ? '<span class="status-badge passed">Passed</span>'
                        : '<span class="status-badge failed">Failed</span>';
                }
            }

            // ── Score display ──
            var scoreText = s.score !== null
                ? '<b>' + s.score + '</b> / ' + s.max_score
                : '<em style="color:#94a3b8;">Not graded yet</em>';

            // ── Answer area: show directly on screen ──
            var answerArea = '';

            if (!s.submission_id) {
                // Student has not submitted anything
                answerArea = '<div class="sub-no-answer"><i class="bi bi-hourglass"></i> No submission yet</div>';

            } else {
                // TEXT answer — show inline, with a toggle to expand/collapse if long
                if (s.answer_text) {
                    var shortText = s.answer_text.length > 200
                        ? s.answer_text.substring(0, 200) + '...'
                        : s.answer_text;

                    answerArea += '<div class="sub-answer-label"><i class="bi bi-pencil-square"></i> Written Answer</div>'
                        + '<div class="sub-text-answer" id="ans-' + s.submission_id + '">'
                        +   '<div class="sub-text-short" id="short-' + s.submission_id + '">'
                        +     escHtml(shortText)
                        +   '</div>'
                        +   '<div class="sub-text-full" id="full-' + s.submission_id + '" style="display:none;">'
                        +     escHtml(s.answer_text)
                        +   '</div>';

                    // Show "Read more" toggle only if text was cut
                    if (s.answer_text.length > 200) {
                        answerArea +=
                            '<button class="sub-toggle" onclick="toggleText(' + s.submission_id + ')">'
                            + 'Read more <i class="bi bi-chevron-down"></i></button>';
                    }
                    answerArea += '</div>';
                }

                // FILE submission — show filename + View button
                if (s.file_path) {
                    var fileUrl  = BASE + '/uploads/submissions/' + encodeURIComponent(s.file_path);
                    var safeName = s.file_path.replace(/'/g, '');
                    var ext      = s.file_path.split('.').pop().toLowerCase();
                    var fileIcon = ['jpg','jpeg','png','gif','webp','svg'].includes(ext) ? 'bi-image'
                                 : ext === 'pdf' ? 'bi-file-earmark-pdf'
                                 : 'bi-file-earmark';

                    answerArea +=
                        '<div class="sub-answer-label"><i class="bi bi-paperclip"></i> Attached File</div>'
                        + '<div class="sub-file-row">'
                        +   '<i class="bi ' + fileIcon + '" style="font-size:20px;"></i>'
                        +   '<span class="sub-filename">' + escHtml(s.file_path) + '</span>'
                        +   '<button class="btn-primary" style="padding:5px 14px; font-size:12px;" '
                        +       'onclick="viewFile(\'' + fileUrl + '\', \'' + safeName + '\')">'
                        +       '<i class="bi bi-eye"></i> View'
                        +   '</button>'
                        +   '<a href="' + fileUrl + '" download class="btn-outline" style="padding:5px 14px; font-size:12px;">'
                        +       '<i class="bi bi-download"></i> Download'
                        +   '</a>'
                        + '</div>';
                }

                // LINK submission — show the URL as a clickable link (only http/https)
                if (s.answer_link) {
                    var linkStr = String(s.answer_link).trim();
                    var isSafeLink = /^https?:\/\//i.test(linkStr);
                    answerArea +=
                        '<div class="sub-answer-label"><i class="bi bi-link-45deg"></i> Submitted Link</div>'
                        + '<div class="sub-link-row">'
                        + (isSafeLink
                            ? '<a href="' + escHtml(linkStr) + '" target="_blank" rel="noopener noreferrer" class="sub-link">'
                              + '<i class="bi bi-box-arrow-up-right"></i> ' + escHtml(linkStr) + '</a>'
                            : '<span class="text-muted">' + escHtml(linkStr) + '</span>')
                        + '</div>';
                }

                // If they submitted but sent nothing (shouldn't normally happen)
                if (!s.answer_text && !s.file_path && !s.answer_link) {
                    answerArea = '<div class="sub-no-answer"><i class="bi bi-question-circle"></i> Submitted without content</div>';
                }
            }

            // ── Grade inputs ──
            var gradeHtml = '';
            if (s.submission_id) {
                gradeHtml =
                    '<div class="sub-grade-row">'
                    + '<input type="number" id="sc-' + s.submission_id + '" '
                    +   'min="0" max="' + s.max_score + '" placeholder="Score" '
                    +   'value="' + (s.score !== null ? s.score : '') + '" '
                    +   'style="width:80px;border:1.5px solid #e2e8f0;border-radius:8px;padding:6px 10px;font-size:13px;">'
                    + '<span style="font-size:13px;color:#64748b;">/ ' + s.max_score + '</span>'
                    + '<input type="text" id="re-' + s.submission_id + '" '
                    +   'placeholder="Remarks (optional)" '
                    +   'value="' + escHtml(s.remarks || '') + '" '
                    +   'style="flex:1;border:1.5px solid #e2e8f0;border-radius:8px;padding:6px 10px;font-size:13px;">'
                    + '<button class="btn-primary" style="padding:6px 16px;font-size:13px;" '
                    +   'onclick="gradeSubmission(' + s.submission_id + ', ' + s.max_score + ')">'
                    +   '<i class="bi bi-check-lg"></i> Save Grade'
                    + '</button>'
                    + '</div>';
            }

            // ── Assemble the student card ──
            html +=
                '<div class="sub-card">'
                // Card header: student name + status + submitted time
                + '<div class="sub-card-header">'
                +   '<div class="sub-avatar">' + s.student_name.charAt(0).toUpperCase() + '</div>'
                +   '<div class="sub-info">'
                +     '<div class="sub-name">' + escHtml(s.student_name) + '</div>'
                +     '<div class="sub-meta">'
                +       (s.submitted_at ? 'Submitted: ' + s.submitted_at : 'Not submitted yet')
                +     '</div>'
                +   '</div>'
                +   '<div style="margin-left:auto; display:flex; align-items:center; gap:10px;">'
                +     '<div style="font-size:13px;">' + scoreText + '</div>'
                +     badge
                +   '</div>'
                + '</div>'
                // Answer section
                + '<div class="sub-card-body">'
                +   answerArea
                + '</div>'
                // Grade section
                + (gradeHtml ? '<div class="sub-card-footer">' + gradeHtml + '</div>' : '')
                + '</div>';
        });

        html += '</div>'; // end .sub-cards
        document.getElementById('submissionsBody').innerHTML = html;
    });
}

// ── Toggle "Read more / Read less" for long text answers ──
function toggleText(id) {
    var shortEl  = document.getElementById('short-' + id);
    var fullEl   = document.getElementById('full-'  + id);
    var btn      = shortEl.parentElement.querySelector('.sub-toggle');
    var expanded = fullEl.style.display !== 'none';

    shortEl.style.display = expanded ? '' : 'none';
    fullEl.style.display  = expanded ? 'none' : '';
    btn.innerHTML = expanded
        ? 'Read more <i class="bi bi-chevron-down"></i>'
        : 'Read less <i class="bi bi-chevron-up"></i>';
}

// ── Simple HTML escaping to prevent XSS in JS-built HTML ──
function escHtml(str) {
    if (!str) return '';
    return String(str)
        .replace(/&/g,  '&amp;')
        .replace(/</g,  '&lt;')
        .replace(/>/g,  '&gt;')
        .replace(/"/g,  '&quot;')
        .replace(/'/g,  '&#39;');
}

// ── Save a grade for a submission (with SweetAlert) ──
function gradeSubmission(submissionId, maxScore) {
    var score   = document.getElementById('sc-' + submissionId).value;
    var remarks = document.getElementById('re-' + submissionId).value;

    if (score === '') {
        Swal.fire({ icon: 'warning', title: 'No score', text: 'Please enter a score first.', confirmButtonColor: '#2563eb' });
        return;
    }
    if (parseInt(score) > maxScore) {
        Swal.fire({ icon: 'error', title: 'Too high', text: 'Score cannot exceed ' + maxScore + '.', confirmButtonColor: '#2563eb' });
        return;
    }

    var fd = new FormData();
    fd.append('action',        'grade');
    fd.append('submission_id', submissionId);
    fd.append('score',         score);
    fd.append('remarks',       remarks);

    fetch(BASE + '/ajax/assignment.php', { method: 'POST', body: fd })
    .then(parseJsonResponse)
    .then(function(res) {
        if (res.success) {
            Swal.fire({
                icon: 'success', title: 'Graded!',
                text: 'Score saved successfully.',
                timer: 1500, showConfirmButton: false
            }).then(function() { location.reload(); });
        } else {
            Swal.fire({ icon: 'error', title: 'Error', text: res.message || 'Could not save grade.', confirmButtonColor: '#2563eb' });
        }
    });
}

// ── Open the edit modal and fill data ──
function showEditModal(id, title, desc, due, max, currentFile, subjectId) {
    document.getElementById('eId').value    = id;
    document.getElementById('eTitle').value = title;
    document.getElementById('eSubject').value = subjectId || '';
    document.getElementById('eDesc').value  = desc;
    document.getElementById('eDue').value   = due;
    document.getElementById('eMax').value   = max;

    // Reset the file tab state
    clearEFile();

    // If this assignment already has a file, show it in the "current file" box
    if (currentFile) {
        document.getElementById('eCurrentFileName').textContent = currentFile;
        document.getElementById('eCurrentFile').style.display  = 'flex';
        document.getElementById('eDropLabel').textContent = 'Drag & drop a REPLACEMENT file here';
    } else {
        document.getElementById('eCurrentFile').style.display  = 'none';
        document.getElementById('eDropLabel').textContent = 'Drag & drop a file here';
    }

    // Start on the Write tab (same as Create modal)
    switchEditTab('write');

    new bootstrap.Modal(document.getElementById('editModal')).show();
}

// ── Switch between Write and File tabs in the Edit modal ──
function switchEditTab(tab) {
    var tabs = document.querySelectorAll('#editModal .instr-tab');
    tabs[0].classList.toggle('active', tab === 'write');
    tabs[1].classList.toggle('active', tab === 'file');
    document.getElementById('eTabWrite').style.display = tab === 'write' ? '' : 'none';
    document.getElementById('eTabFile').style.display  = tab === 'file'  ? '' : 'none';
}

// ── Drag-and-drop helpers for the Edit modal file zone ──
function onEDragOver(e)  { e.preventDefault(); document.getElementById('eDropZone').classList.add('dragover'); }
function onEDragLeave(e) { document.getElementById('eDropZone').classList.remove('dragover'); }
function onEDrop(e) {
    e.preventDefault();
    document.getElementById('eDropZone').classList.remove('dragover');
    var file = e.dataTransfer.files[0];
    if (file) onEFileSelected(file);
}

// ── A new file was chosen for the edit modal ──
function onEFileSelected(file) {
    if (!file) return;
    document.getElementById('eFileName').textContent = file.name + ' (' + (file.size / 1024).toFixed(1) + ' KB)';
    document.getElementById('eFilePreview').style.display = 'flex';
    // Copy the file into the real input so FormData can send it
    var dt = new DataTransfer();
    dt.items.add(file);
    document.getElementById('eFileInput').files = dt.files;
}

// ── Clear newly selected file from the edit modal ──
function clearEFile() {
    document.getElementById('eFileInput').value = '';
    document.getElementById('eFilePreview').style.display = 'none';
    document.getElementById('eFileName').textContent = '';
}

// ── Teacher clicks "Remove file" — mark that the current file should be deleted ──
function removeCurrentFile() {
    // Hide the current file box and mark it for removal with a hidden flag
    document.getElementById('eCurrentFile').style.display = 'none';
    // We use the filename input as a removal flag: empty = remove
    document.getElementById('eCurrentFileName').textContent = '';
    document.getElementById('eDropLabel').textContent = 'Drag & drop a file here';
    Swal.fire({ icon: 'info', title: 'File will be removed', text: 'The attached file will be deleted when you save.', timer: 2000, showConfirmButton: false });
}

// ── Save the edited assignment ──
function saveEdit() {
    var title = document.getElementById('eTitle').value.trim();
    if (!title) {
        Swal.fire({ icon: 'warning', title: 'Title required', text: 'Please enter an assignment title.', confirmButtonColor: '#2563eb' });
        return;
    }

    var fd = new FormData();
    fd.append('action',      'update');
    fd.append('id',          document.getElementById('eId').value);
    fd.append('title',       title);
    fd.append('subject_id',  document.getElementById('eSubject').value);
    fd.append('description', document.getElementById('eDesc').value);
    fd.append('due_date',    document.getElementById('eDue').value);
    fd.append('max_score',   document.getElementById('eMax').value);

    // Check if teacher removed the current file
    var currentFileRemoved = document.getElementById('eCurrentFile').style.display === 'none'
                          && document.getElementById('eCurrentFileName').textContent === '';
    fd.append('remove_file', currentFileRemoved ? '1' : '0');

    // Check if teacher uploaded a replacement file
    var newFile = document.getElementById('eFileInput');
    if (newFile.files.length > 0) {
        fd.append('attachment', newFile.files[0]);
    }

    fetch(BASE + '/ajax/assignment.php', { method: 'POST', body: fd })
    .then(parseJsonResponse)
    .then(function(res) {
        if (res.success) {
            bootstrap.Modal.getInstance(document.getElementById('editModal')).hide();
            Swal.fire({
                icon: 'success', title: 'Updated!',
                text: 'Assignment saved successfully.',
                timer: 1500, showConfirmButton: false
            }).then(function() { location.reload(); });
        } else {
            Swal.fire({ icon: 'error', title: 'Error', text: res.message || 'Could not update.', confirmButtonColor: '#2563eb' });
        }
    });
}

// ── Delete an assignment with SweetAlert confirm ──
function toggleAssignmentActive(id, makeActive) {
    var fd = new FormData();
    fd.append('action', 'toggle_active');
    fd.append('id', id);
    fd.append('is_active', makeActive ? 1 : 0);
    fetch(BASE + '/ajax/assignment.php', { method: 'POST', body: fd })
    .then(parseJsonResponse)
    .then(function(res) {
        if (res.success) {
            Swal.fire({ icon: 'success', title: 'Updated', text: res.message, timer: 1200, showConfirmButton: false })
                .then(function() { location.reload(); });
        } else {
            Swal.fire({ icon: 'error', title: 'Error', text: res.message || 'Could not update.' });
        }
    });
}

function deleteAssignment(id, title) {
    Swal.fire({
        icon: 'warning',
        title: 'Delete Assignment?',
        html: 'You are about to delete <b>' + escHtml(title) + '</b>.<br>All student submissions will also be removed.',
        showCancelButton: true,
        confirmButtonText: '<i class="bi bi-trash3"></i> Yes, Delete',
        confirmButtonColor: '#ef4444',
        cancelButtonText: 'Cancel',
        focusCancel: true  // focus Cancel by default so user doesn't accidentally delete
    }).then(function(result) {
        if (!result.isConfirmed) return;

        var fd = new FormData();
        fd.append('action', 'delete');
        fd.append('id', id);

        fetch(BASE + '/ajax/assignment.php', { method: 'POST', body: fd })
        .then(parseJsonResponse)
        .then(function(res) {
            if (res.success) {
                Swal.fire({
                    icon: 'success', title: 'Deleted!',
                    text: 'The assignment has been removed.',
                    timer: 1500, showConfirmButton: false
                }).then(function() { location.reload(); });
            } else {
                Swal.fire({ icon: 'error', title: 'Error', text: res.message, confirmButtonColor: '#2563eb' });
            }
        });
    });
}
</script>
