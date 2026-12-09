<?php
// student/assignments.php
// Students can: view assignments, download teacher files, submit their answer (text / file / link)

require_once __DIR__ . '/../includes/config.php';
require_student();
header('Location: ' . BASE_URL . '/student/quizzes.php');
exit;

$uid = $_SESSION['user_id'];

$subject_id = isset($_GET['subject_id']) ? (int) $_GET['subject_id'] : 0;
if ($subject_id > 0 && !student_enrolled_in_subject($uid, $subject_id)) {
    $subject_id = 0;
}
$subject_filter = $subject_id > 0 ? "AND a.subject_id = $subject_id" : "";

// Get all active assignments + this student's submission status from their enrolled subjects
$res = mysqli_query($conn, "
    SELECT a.*,
           sub.id           AS submission_id,
           sub.score        AS my_score,
           sub.remarks      AS my_remarks,
           sub.submitted_at AS my_submitted_at,
           sub.answer_text  AS my_answer_text,
           sub.file_path    AS my_file,
           sub.answer_link  AS my_link,
           sbj.subject_name, sbj.subject_code
    FROM assignments a
    LEFT JOIN assignment_submissions sub
           ON sub.assignment_id = a.id AND sub.student_id = $uid
    JOIN enrollments e ON e.subject_id = a.subject_id AND e.student_id = $uid
    JOIN subjects sbj ON sbj.id = a.subject_id
    WHERE a.is_active = 1 $subject_filter
    ORDER BY a.due_date ASC
");

$assignments = [];
while ($row = mysqli_fetch_assoc($res)) {
    $assignments[] = $row;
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
        <div class="card-box">
            <div class="card-box-header">
                <span class="card-box-title">My Assignments</span>
                <small class="text-muted-sm">Passing score: <?= PASS_MIN ?>%</small>
            </div>

            <div class="table-responsive">
                <table class="table-custom">
                    <thead>
                        <tr>
                            <th>Subject</th>
                            <th>Assignment</th>
                            <th>Due Date</th>
                            <th>Max Score</th>
                            <th>My Score</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($assignments)): ?>
                        <tr><td colspan="7">
                            <div class="empty-state">
                                <i class="bi bi-folder2-open"></i>
                                <p>No assignments available yet.</p>
                            </div>
                        </td></tr>
                    <?php else: ?>
                        <?php foreach ($assignments as $a):
                            $submitted = $a['submission_id'] !== null;
                            $graded    = $submitted && $a['my_score'] !== null;
                            $pct       = $graded ? getPct((int)$a['my_score'], (int)$a['max_score']) : 0;
                            $passed    = $graded && $pct >= PASS_MIN;
                            $isDueSoon = $a['due_date'] && (strtotime($a['due_date']) - time()) < 86400 * 3 && strtotime($a['due_date']) > time();
                        ?>
                        <tr>
                            <td><span class="badge-cat bg-secondary text-white"><?= htmlspecialchars($a['subject_code']) ?></span></td>
                            <td>
                                <div class="fw-700"><?= htmlspecialchars($a['title']) ?></div>

                                <?php if ($a['description']): ?>
                                <div class="text-muted-sm"><?= htmlspecialchars(substr($a['description'], 0, 80)) ?>...</div>
                                <?php endif; ?>

                                <?php if ($a['attachment_path']): ?>
                                <!-- Button opens the file viewer modal (no auto-download) -->
                                <button type="button" class="attach-badge"
                                    onclick="viewFile('<?= BASE_URL ?>/uploads/assignments/<?= urlencode($a['attachment_path']) ?>', '<?= htmlspecialchars(addslashes($a['attachment_path'])) ?>')">
                                    <i class="bi bi-eye"></i> View Instructions File
                                </button>
                                <?php endif; ?>
                            </td>

                            <td class="<?= $isDueSoon ? 'due-soon' : 'text-muted-sm' ?>">
                                <?= $a['due_date'] ? date('M j, Y', strtotime($a['due_date'])) : 'No due date' ?>
                                <?= $isDueSoon ? '<br><small>Due soon!</small>' : '' ?>
                            </td>

                            <td><?= $a['max_score'] ?> pts</td>

                            <td>
                                <?php if ($graded): ?>
                                    <b><?= $a['my_score'] ?></b>/<?= $a['max_score'] ?>
                                    <span class="text-muted-sm">(<?= $pct ?>%)</span>
                                    <?php if ($a['my_remarks']): ?>
                                        <br><small class="text-muted-sm">Remarks: <?= htmlspecialchars($a['my_remarks']) ?></small>
                                    <?php endif; ?>
                                <?php elseif ($submitted): ?>
                                    <span class="text-muted-sm">Awaiting grade...</span>
                                <?php else: ?>
                                    <span class="text-muted-sm">—</span>
                                <?php endif; ?>
                            </td>

                            <td>
                                <?php if (!$submitted): ?>
                                    <span class="status-badge not-submitted">Not Submitted</span>
                                <?php elseif (!$graded): ?>
                                    <span class="status-badge pending">Submitted</span>
                                <?php elseif ($passed): ?>
                                    <span class="status-badge passed">Passed</span>
                                <?php else: ?>
                                    <span class="status-badge failed">Failed</span>
                                <?php endif; ?>
                            </td>

                            <td>
                                <?php if (!$submitted): ?>
                                    <!-- Not submitted yet → show Submit button -->
                                    <button class="btn-primary" style="padding:6px 14px; font-size:13px;"
                                        onclick="openSubmitModal(
                                            <?= $a['id'] ?>,
                                            '<?= htmlspecialchars(addslashes($a['title'])) ?>'
                                        )">
                                        <i class="bi bi-send"></i> Submit
                                    </button>
                                <?php else: ?>
                                    <!-- Already submitted → show what they submitted -->
                                    <div style="font-size:13px; color:#22c55e; font-weight:600;">
                                        <i class="bi bi-check2-circle"></i> Submitted
                                    </div>
                                    <?php if ($a['my_file']): ?>
                                    <!-- Button opens file viewer (no auto-download) -->
                                    <button type="button" class="attach-badge" style="margin-top:4px;"
                                        onclick="viewFile('<?= BASE_URL ?>/uploads/submissions/<?= urlencode($a['my_file']) ?>', '<?= htmlspecialchars(addslashes($a['my_file'])) ?>')">
                                        <i class="bi bi-file-earmark-eye"></i> View Your File
                                    </button>
                                    <?php endif; ?>
                                    <?php if ($a['my_link'] && preg_match('#^https?://#i', trim((string) $a['my_link']))): ?>
                                    <a href="<?= htmlspecialchars($a['my_link'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer"
                                       class="attach-badge" style="margin-top:4px;">
                                        <i class="bi bi-link-45deg"></i> Your link
                                    </a>
                                    <?php endif; ?>
                                <?php endif; ?>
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
     SUBMIT ASSIGNMENT MODAL
     Students can submit via: text / file / link
══════════════════════════════════════════ -->
<div class="modal fade" id="submitModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="submitModalTitle">Submit Assignment</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p style="font-size:13px; color:#64748b; margin-bottom:16px;">
                    Choose how you want to submit your answer:
                </p>

                <!-- Tab buttons: pick submission type -->
                <div class="instr-tabs" style="margin-bottom:16px;">
                    <button type="button" class="instr-tab active" onclick="switchSubmitTab('text')">
                        <i class="bi bi-pencil"></i> Write Answer
                    </button>
                    <button type="button" class="instr-tab" onclick="switchSubmitTab('file')">
                        <i class="bi bi-paperclip"></i> Upload File
                    </button>
                    <button type="button" class="instr-tab" onclick="switchSubmitTab('link')">
                        <i class="bi bi-link-45deg"></i> Paste Link
                    </button>
                </div>

                <!-- MODE 1: Text answer -->
                <div id="sTabText">
                    <label class="form-label" style="font-size:13px; font-weight:600;">Your Answer</label>
                    <textarea id="sAnswerText" class="form-control" rows="6"
                        placeholder="Type your answer here..."></textarea>
                </div>

                <!-- MODE 2: File upload -->
                <div id="sTabFile" style="display:none;">
                    <div class="drop-zone" id="sDropZone"
                         ondragover="onSDragOver(event)"
                         ondragleave="onSDragLeave(event)"
                         ondrop="onSDrop(event)"
                         onclick="document.getElementById('sFileInput').click()">
                        <i class="bi bi-cloud-upload" style="font-size:36px; color:#2563eb;"></i>
                        <p style="margin:10px 0 4px; font-weight:600;">Drag &amp; drop your file here</p>
                        <p style="font-size:13px; color:#64748b;">or click to browse — any file type</p>
                        <input type="file" id="sFileInput" style="display:none;"
                               onchange="onSFileSelected(this.files[0])">
                    </div>
                    <div id="sFilePreview" style="display:none; margin-top:10px;" class="file-preview-box">
                        <i class="bi bi-file-earmark-check"></i>
                        <span id="sFileName">No file</span>
                        <button type="button" onclick="clearSFile()" style="background:none;border:none;color:#ef4444;cursor:pointer;margin-left:auto;">
                            <i class="bi bi-x-lg"></i>
                        </button>
                    </div>
                </div>

                <!-- MODE 3: Paste a link -->
                <div id="sTabLink" style="display:none;">
                    <label class="form-label" style="font-size:13px; font-weight:600;">Your Link</label>
                    <div style="position:relative;">
                        <i class="bi bi-link-45deg" style="position:absolute;left:12px;top:50%;transform:translateY(-50%);color:#94a3b8;"></i>
                        <input type="url" id="sAnswerLink" class="form-control" style="padding-left:34px;"
                            placeholder="https://drive.google.com/... or any URL">
                    </div>
                    <small class="text-muted-sm" style="margin-top:6px; display:block;">
                        Paste a link to your Google Drive, GitHub, Figma, or any file-sharing link.
                    </small>
                </div>

            </div>
            <div class="modal-footer">
                <button class="btn-outline" data-bs-dismiss="modal">Cancel</button>
                <button class="btn-primary" onclick="doSubmit()">
                    <i class="bi bi-send"></i> Submit Assignment
                </button>
            </div>
        </div>
    </div>
</div>

<!-- File Viewer Modal: image/PDF inline, other types show download button -->
<div class="modal fade" id="fileViewerModal" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="fileViewerTitle">File Preview</h5>
                <div style="margin-left:auto; display:flex; gap:8px; align-items:center;">
                    <!-- Always show a Download button as backup -->
                    <a id="fileViewerDownload" href="#" download class="btn-outline" style="font-size:13px; padding:6px 14px;">
                        <i class="bi bi-download"></i> Download
                    </a>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
            </div>
            <div class="modal-body" id="fileViewerBody"
                 style="min-height:400px; display:flex; align-items:center; justify-content:center; padding:0;">
                <!-- viewFile() puts content here -->
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>

<style>
/* Same styles as teacher page for tabs, drop zone, etc. */
.instr-tabs { display:flex; gap:8px; }
.instr-tab {
    padding:7px 14px;
    border:2px solid #e2e8f0;
    border-radius:8px;
    background:#fff;
    font-size:13px; font-weight:600;
    cursor:pointer; color:#64748b;
    transition:all .2s;
    display:flex; align-items:center; gap:6px;
}
.instr-tab.active { border-color:#2563eb; background:#eff6ff; color:#2563eb; }

.drop-zone {
    border:2px dashed #cbd5e1;
    border-radius:12px;
    padding:32px 20px;
    text-align:center;
    cursor:pointer;
    background:#f8fafc;
    transition:all .2s;
}
.drop-zone.dragover { border-color:#2563eb; background:#eff6ff; }
.drop-zone:hover    { border-color:#94a3b8; }

.file-preview-box {
    display:flex; align-items:center; gap:10px;
    background:#f0fdf4; border:1px solid #bbf7d0;
    border-radius:8px; padding:10px 14px;
    font-size:14px; font-weight:600; color:#166534;
}

.attach-badge {
    display:inline-flex; align-items:center; gap:4px;
    font-size:12px; color:#7c3aed;
    background:#f3e8ff; border-radius:5px;
    padding:2px 8px; text-decoration:none;
    border: none; cursor: pointer;
}
.attach-badge:hover { background:#e9d5ff; }

/* ── File viewer modal ── */
#fileViewerBody iframe {
    width:100%; height:70vh; border:none; display:block;
}
#fileViewerBody img {
    max-width:100%; max-height:70vh; object-fit:contain;
    display:block; margin:auto; padding:16px;
}
.viewer-unsupported {
    text-align:center; padding:48px 24px; color:#64748b;
}
.viewer-unsupported .bi { font-size:52px; opacity:.4; display:block; margin-bottom:16px; }
.viewer-unsupported p   { font-size:15px; margin-bottom:20px; }
</style>

<script>
const BASE = '<?= BASE_URL ?>';

// ── Open the file viewer modal ──
// url      = full URL to the file
// filename = the file name, used to detect what type it is
function escViewer(str) {
    return String(str || '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#39;');
}

function viewFile(url, filename) {
    var ext  = String(filename || '').split('.').pop().toLowerCase();
    var safeUrl  = escViewer(url);
    var safeFile = escViewer(filename);
    var safeExt  = escViewer(ext);
    var body = document.getElementById('fileViewerBody');

    document.getElementById('fileViewerTitle').textContent   = filename;
    document.getElementById('fileViewerDownload').href = url;

    if (['jpg','jpeg','png','gif','bmp','webp'].includes(ext)) {
        // Show image inline
        body.innerHTML = '<img src="' + safeUrl + '" alt="' + safeFile + '">';

    } else if (ext === 'pdf') {
        // Embed PDF in an iframe
        body.innerHTML = '<iframe src="' + safeUrl + '" title="' + safeFile + '"></iframe>';

    } else {
        // Can't preview in browser — show download button
        body.innerHTML =
            '<div class="viewer-unsupported">'
            + '<i class="bi bi-file-earmark-x"></i>'
            + '<p>Cannot preview <b>.' + safeExt + '</b> files in the browser.</p>'
            + '<a href="' + safeUrl + '" download class="btn-primary" style="display:inline-flex;">'
            + '<i class="bi bi-download"></i>&nbsp; Download File</a>'
            + '</div>';
    }

    new bootstrap.Modal(document.getElementById('fileViewerModal')).show();
}

// Which assignment is being submitted
var currentAssignmentId = null;
// Which submit tab is active: 'text', 'file', or 'link'
var currentSubmitTab = 'text';

// ── Open the submit modal ──
function openSubmitModal(id, title) {
    currentAssignmentId = id;
    currentSubmitTab    = 'text';

    // Reset all fields
    document.getElementById('sAnswerText').value = '';
    document.getElementById('sAnswerLink').value = '';
    clearSFile();
    switchSubmitTab('text');

    document.getElementById('submitModalTitle').textContent = 'Submit: ' + title;
    new bootstrap.Modal(document.getElementById('submitModal')).show();
}

// ── Switch submit tab (text / file / link) ──
function switchSubmitTab(tab) {
    currentSubmitTab = tab;
    var tabs = document.querySelectorAll('#submitModal .instr-tab');
    tabs[0].classList.toggle('active', tab === 'text');
    tabs[1].classList.toggle('active', tab === 'file');
    tabs[2].classList.toggle('active', tab === 'link');

    document.getElementById('sTabText').style.display = tab === 'text' ? '' : 'none';
    document.getElementById('sTabFile').style.display = tab === 'file' ? '' : 'none';
    document.getElementById('sTabLink').style.display = tab === 'link' ? '' : 'none';
}

// ── Drag-and-drop for student file ──
function onSDragOver(e)  { e.preventDefault(); document.getElementById('sDropZone').classList.add('dragover'); }
function onSDragLeave(e) { document.getElementById('sDropZone').classList.remove('dragover'); }
function onSDrop(e) {
    e.preventDefault();
    document.getElementById('sDropZone').classList.remove('dragover');
    var file = e.dataTransfer.files[0];
    if (file) onSFileSelected(file);
}

// ── File chosen by student ──
function onSFileSelected(file) {
    if (!file) return;
    document.getElementById('sFileName').textContent = file.name + ' (' + (file.size / 1024).toFixed(1) + ' KB)';
    document.getElementById('sFilePreview').style.display = 'flex';

    // Put the file into the real input so we can send it with FormData
    var dt = new DataTransfer();
    dt.items.add(file);
    document.getElementById('sFileInput').files = dt.files;
}

function clearSFile() {
    document.getElementById('sFileInput').value   = '';
    document.getElementById('sFilePreview').style.display = 'none';
    document.getElementById('sFileName').textContent = '';
}

// ── Send the submission ──
function doSubmit() {
    if (!currentAssignmentId) return;

    var fd = new FormData();
    fd.append('action',        'submit');
    fd.append('assignment_id', currentAssignmentId);

    // Add the right data based on which tab is active
    if (currentSubmitTab === 'text') {
        var text = document.getElementById('sAnswerText').value.trim();
        if (!text) { Swal.fire({ icon: 'warning', title: 'Required', text: 'Please write your answer.' }); return; }
        fd.append('answer_text', text);

    } else if (currentSubmitTab === 'file') {
        var fileInput = document.getElementById('sFileInput');
        if (fileInput.files.length === 0) { Swal.fire({ icon: 'warning', title: 'Required', text: 'Please select a file.' }); return; }
        fd.append('student_file', fileInput.files[0]);

    } else if (currentSubmitTab === 'link') {
        var link = document.getElementById('sAnswerLink').value.trim();
        if (!link) { Swal.fire({ icon: 'warning', title: 'Required', text: 'Please paste a link.' }); return; }
        fd.append('answer_link', link);
    }

    fetch(BASE + '/ajax/assignment.php', { method: 'POST', body: fd })
    .then(parseJsonResponse)
    .then(function(res) {
        if (res.success) {
            Swal.fire({
                icon: 'success',
                title: 'Submitted!',
                text: 'Your assignment has been submitted successfully.',
                timer: 2000,
                showConfirmButton: false
            }).then(function() {
                bootstrap.Modal.getInstance(document.getElementById('submitModal')).hide();
                location.reload();
            });
        } else {
            Swal.fire({
                icon: 'error',
                title: 'Submission Failed',
                text: res.message || 'Could not submit. Please try again.',
                confirmButtonColor: '#2563eb'
            });
        }
    });
}
</script>
