<?php
require_once __DIR__ . '/../includes/config.php';
require_admin();

$sections = list_sections(true);
$section_id = (int) ($_GET['section_id'] ?? 0);
$selected_section = $section_id > 0 ? db_fetch_one('SELECT * FROM sections WHERE id=?', 'i', $section_id) : null;
$roster = [];
if ($selected_section) {
    $roster = db_fetch_all(
        "SELECT u.id,u.full_name,u.student_number,u.email,
                (SELECT COUNT(*) FROM results r WHERE r.student_id=u.id) AS quiz_count,
                (SELECT GROUP_CONCAT(DISTINCT CONCAT(s.subject_code,' — ',t.full_name) ORDER BY s.subject_code SEPARATOR ', ')
                 FROM enrollments e JOIN subjects s ON s.id=e.subject_id
                 JOIN users t ON t.id=s.teacher_id
                 WHERE e.student_id=u.id AND s.section_id=? AND s.school_year=?) AS classes
         FROM users u WHERE u.role='student' AND u.section_id=? ORDER BY u.full_name",
        'isi', $section_id, $selected_section['school_year'], $section_id
    );
}

$pageTitle='Sections'; $currentPage='sections';
include __DIR__ . '/../includes/header.php';
?>
<meta name="base-url" content="<?= BASE_URL ?>">
<div class="app-layout"><?php include __DIR__ . '/../includes/sidebar.php'; ?>
<div class="main-content">
    <div class="topbar"><div class="topbar-left"><button class="sidebar-toggle" id="sidebarToggle"><i class="bi bi-list"></i></button><span class="topbar-title">Sections</span></div><div class="topbar-right"><div class="topbar-user"><div class="user-avatar" style="background:#ef4444;"><i class="bi bi-shield-lock-fill"></i></div><span><?= htmlspecialchars($_SESSION['full_name']) ?> (Admin)</span></div></div></div>
    <div class="page-content">
        <?php if ($selected_section): ?>
            <div class="d-flex justify-content-between align-items-start mb-4 flex-wrap gap-2">
                <div>
                    <a href="<?= BASE_URL ?>/admin/sections.php" class="btn btn-outline btn-sm mb-3"><i class="bi bi-arrow-left"></i> All Sections</a>
                    <h2 class="mb-1"><?= htmlspecialchars($selected_section['section_code']) ?></h2>
                    <div class="text-muted-sm"><?= htmlspecialchars((string) ($selected_section['program'] ?? 'Program not set')) ?> · <?= htmlspecialchars((string) ($selected_section['year_level'] ?? 'Year not set')) ?> · <?= htmlspecialchars((string) ($selected_section['school_year'] ?? '')) ?></div>
                </div>
                <button class="btn btn-primary btn-sm" onclick='openSection(<?= json_encode($selected_section, JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP|JSON_HEX_TAG) ?>)'><i class="bi bi-pencil"></i> Edit Section</button>
            </div>
            <div class="card-box">
                <div class="card-box-header"><span class="card-box-title">Students in this section</span><span class="text-muted-sm"><?= count($roster) ?> students</span></div>
                <div class="table-responsive"><table class="table-custom">
                    <thead><tr><th>Student</th><th>Student ID</th><th>Email</th><th>Classes / Teachers</th><th>Quizzes Taken</th></tr></thead>
                    <tbody>
                    <?php if (!$roster): ?><tr><td colspan="5"><div class="empty-state"><i class="bi bi-people"></i><p>No students are assigned to this section yet.</p><a href="<?= BASE_URL ?>/admin/students.php">Manage students</a></div></td></tr>
                    <?php else: foreach($roster as $student): ?><tr>
                        <td class="fw-700"><?= htmlspecialchars($student['full_name']) ?></td>
                        <td><?= htmlspecialchars($student['student_number'] ?: '—') ?></td>
                        <td><?= htmlspecialchars($student['email']) ?></td>
                        <td><?= htmlspecialchars($student['classes'] ?: 'No classes assigned') ?></td>
                        <td><span class="badge-cat"><?= (int)$student['quiz_count'] ?></span></td>
                    </tr><?php endforeach; endif; ?>
                    </tbody>
                </table></div>
            </div>
        <?php else: ?>
            <div class="alert alert-info py-2 small">Create sections here, assign students from the Students page, then connect each class and teacher on the Classes page. Select a section to view its roster.</div>
            <div class="d-flex justify-content-between align-items-center mb-4"><div><h2 class="mb-1">Sections</h2><p class="text-muted-sm mb-0">Open a section to see its student roster.</p></div><button class="btn btn-primary btn-sm" onclick="openSection()"><i class="bi bi-plus-lg"></i> Add Section</button></div>
            <div class="card-box">
                <div class="card-box-header flex-wrap gap-2">
                    <span class="card-box-title">All Sections (<span id="sectionCount"><?= count($sections) ?></span>)</span>
                    <div class="d-flex gap-2 flex-wrap align-items-center">
                        <select id="sectionYearFilter" class="form-select form-select-sm" style="width:auto;">
                            <option value="">All Years</option>
                            <option value="1st Year">1st Year</option>
                            <option value="2nd Year">2nd Year</option>
                            <option value="3rd Year">3rd Year</option>
                            <option value="4th Year">4th Year</option>
                        </select>
                        <select id="sectionStatusFilter" class="form-select form-select-sm" style="width:auto;">
                            <option value="">All Status</option>
                            <option value="Active">Active</option>
                            <option value="Inactive">Inactive</option>
                        </select>
                        <div class="search-bar">
                            <i class="bi bi-search"></i>
                            <input type="text" id="sectionSearch" placeholder="Search section or program...">
                        </div>
                        <button type="button" id="sectionResetFilter" class="btn btn-outline btn-sm" style="display:none;"><i class="bi bi-x-circle"></i> Reset</button>
                    </div>
                </div>
                <div class="table-responsive"><table class="table-custom">
                <thead><tr><th>Section</th><th>School Year</th><th>Students</th><th>Classes</th><th>Status</th><th>Actions</th></tr></thead>
                <tbody id="sectionTableBody">
                <?php if (!$sections): ?><tr><td colspan="6" class="text-center text-muted p-4">No sections have been created.</td></tr>
                <?php else: foreach($sections as $section): ?><tr>
                    <td><a class="fw-700" href="<?= BASE_URL ?>/admin/sections.php?section_id=<?= (int)$section['id'] ?>"><?= htmlspecialchars($section['section_code']) ?></a><div class="text-muted-sm"><?= htmlspecialchars(($section['program'] ?: 'Program not set').' · '.($section['year_level'] ?: 'Year not set')) ?></div></td>
                    <td><?= htmlspecialchars($section['school_year']) ?></td>
                    <td><a href="<?= BASE_URL ?>/admin/sections.php?section_id=<?= (int)$section['id'] ?>"><?= (int)$section['student_count'] ?> students</a></td>
                    <td><?= (int)$section['class_count'] ?></td>
                    <td><span class="badge <?= $section['is_active']?'bg-success':'bg-secondary' ?>"><?= $section['is_active']?'Active':'Inactive' ?></span></td>
                    <td><button class="btn-icon view" title="Edit section" onclick='openSection(<?= json_encode($section, JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP|JSON_HEX_TAG) ?>)'><i class="bi bi-pencil"></i></button> <button class="btn-icon del" title="Toggle status" onclick="toggleSection(<?= (int)$section['id'] ?>)"><i class="bi bi-power"></i></button></td>
                </tr><?php endforeach; endif; ?>
                </tbody>
            </table></div></div>
        <?php endif; ?>
    </div>
</div></div>

<div class="modal fade" id="sectionModal" tabindex="-1"><div class="modal-dialog"><div class="modal-content"><div class="modal-header"><h5 class="modal-title">Section</h5><button class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><form id="sectionForm"><input type="hidden" id="sec_id" value="0"><div class="mb-3"><label class="form-label">Program *</label><input class="form-control" id="sec_program" placeholder="BS Information Technology" required></div><div class="row g-3"><div class="col-6"><label class="form-label">Year Level *</label><input class="form-control" id="sec_level" placeholder="3rd Year" required></div><div class="col-6"><label class="form-label">Section Code *</label><input class="form-control" id="sec_code" placeholder="3D" required></div></div><div class="mt-3"><label class="form-label">School Year *</label><input class="form-control" id="sec_sy" placeholder="2025-2026" required></div></form></div><div class="modal-footer"><button class="btn btn-outline" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" onclick="saveSection()">Save Section</button></div></div></div></div>
<?php ob_start(); ?><script>
const sectionModal=bootstrap.Modal.getOrCreateInstance(document.getElementById('sectionModal')); const baseUrl=document.querySelector('meta[name="base-url"]').content;
function openSection(s=null){const f=document.getElementById('sectionForm');f.reset();document.getElementById('sec_id').value=s?.id||0;document.getElementById('sec_code').value=s?.section_code||'';document.getElementById('sec_program').value=s?.program||'';document.getElementById('sec_level').value=s?.year_level||'';document.getElementById('sec_sy').value=s?.school_year||'';sectionModal.show();}
function saveSection(){const f=document.getElementById('sectionForm');if(!f.checkValidity()){f.reportValidity();return;}const btn=document.querySelector('#sectionModal .btn-primary');if(btn&&btn.disabled)return;if(btn){btn.disabled=true;}const d=new FormData();d.append('action','save');d.append('id',document.getElementById('sec_id').value);d.append('section_code',document.getElementById('sec_code').value.trim());d.append('program',document.getElementById('sec_program').value.trim());d.append('year_level',document.getElementById('sec_level').value.trim());d.append('school_year',document.getElementById('sec_sy').value.trim());fetch(baseUrl+'/ajax/section.php',{method:'POST',body:d}).then(parseJsonResponse).then(r=>{if(btn)btn.disabled=false;if(r.success){Swal.fire({icon:'success',title:'Saved',text:r.message,timer:1200,showConfirmButton:false}).then(()=>location.reload());}else{Swal.fire('Error',r.message||'Could not save section.','error');}}).catch(()=>{if(btn)btn.disabled=false;Swal.fire('Error','Server connection failed.','error');});}
function toggleSection(id){Swal.fire({title:'Change section status?',text:'Inactive sections cannot be assigned to new classes or students.',icon:'question',showCancelButton:true,confirmButtonColor:'#2563eb',confirmButtonText:'Yes, update'}).then(res=>{if(!res.isConfirmed)return;const d=new FormData();d.append('action','toggle');d.append('id',id);fetch(baseUrl+'/ajax/section.php',{method:'POST',body:d}).then(parseJsonResponse).then(r=>r.success?location.reload():Swal.fire('Error',r.message||'Could not update status.','error')).catch(()=>Swal.fire('Error','Server connection failed.','error'));});}
if(document.getElementById('sectionTableBody')){initTableControls({tbodyId:'sectionTableBody',searchId:'sectionSearch',countId:'sectionCount',resetId:'sectionResetFilter',perPage:10,filters:[{id:'sectionYearFilter',colIndex:0},{id:'sectionStatusFilter',colIndex:4}]});}
</script><?php $pageScripts=ob_get_clean(); include __DIR__ . '/../includes/footer.php'; ?>
