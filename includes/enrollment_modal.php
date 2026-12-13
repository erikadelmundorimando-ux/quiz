<!-- Shared enrollment modal: existing students + register new -->
<div class="modal fade" id="enrollmentModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold">Class List — <span id="enrollmentSubjectName"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="enroll_subject_id">

                <ul class="nav nav-tabs mb-3" role="tablist">
                    <li class="nav-item">
                        <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tabExisting" type="button">
                            <i class="bi bi-people"></i> Existing Students
                        </button>
                    </li>
                    <?php if (is_admin()): ?>
                    <li class="nav-item">
                        <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabNew" type="button">
                            <i class="bi bi-person-plus"></i> Register New
                        </button>
                    </li>
                    <?php endif; ?>
                    <li class="nav-item">
                        <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabImportCsv" type="button">
                            <i class="bi bi-file-earmark-arrow-up"></i> Import CSV
                        </button>
                    </li>
                </ul>

                <div class="tab-content">
                    <div class="tab-pane fade show active" id="tabExisting">
                        <p class="text-muted small">Select students already in the system. Each student shows <strong>all</strong> classes they are in and who teaches each one.
                            <span class="badge-cat">This class</span> <span class="badge-enroll-other">Other class</span></p>
                        <div class="row g-2 mb-3">
                            <div class="col-md-8">
                                <input type="text" id="enrollStudentSearch" class="form-control" placeholder="Search name, ID, section, username..." onkeyup="filterEnrollStudents()">
                            </div>
                            <div class="col-md-4">
                                <select id="quickAddStudent" class="form-select" onchange="quickEnrollStudent(this)">
                                    <option value="">Quick add one student...</option>
                                </select>
                            </div>
                        </div>
                        <div class="list-group list-group-flush border rounded" id="studentList" style="max-height:320px;overflow-y:auto">
                            <div class="text-center p-3 text-muted">Loading...</div>
                        </div>
                    </div>
                    <?php if (is_admin()): ?>
                    <div class="tab-pane fade" id="tabNew">
                        <p class="text-muted small">Create a new student account and add them to this class immediately.</p>
                        <form id="registerEnrollForm" onsubmit="return false;">
                            <div class="row g-2">
                                <div class="col-6">
                                    <label class="form-label">First name *</label>
                                    <input type="text" class="form-control" id="reg_firstname" required>
                                </div>
                                <div class="col-6">
                                    <label class="form-label">Last name *</label>
                                    <input type="text" class="form-control" id="reg_lastname" required>
                                </div>
                                <div class="col-6">
                                    <label class="form-label">Student ID #</label>
                                    <input type="text" class="form-control" id="reg_student_number">
                                </div>
                                <div class="col-6">
                                    <label class="form-label">Section</label>
                                    <input type="text" class="form-control" id="reg_section">
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Email *</label>
                                    <input type="email" class="form-control" id="reg_email" required>
                                </div>
                                <div class="col-6">
                                    <label class="form-label">Username *</label>
                                    <input type="text" class="form-control" id="reg_username" required>
                                </div>
                                <div class="col-6">
                                    <label class="form-label">Password *</label>
                                    <input type="password" class="form-control" id="reg_password" required minlength="6">
                                </div>
                            </div>
                            <button type="button" class="btn btn-primary mt-3 w-100" id="registerEnrollBtn" onclick="registerAndEnroll()">
                                <i class="bi bi-person-check"></i> Register &amp; Add to Class
                            </button>
                        </form>
                    </div>
                    <?php endif; ?>
                    <div class="tab-pane fade" id="tabImportCsv">
                        <div class="d-flex justify-content-between align-items-center gap-2 p-2 px-3 mb-3 rounded border bg-light">
                            <div class="small">
                                <?php if (is_admin()): ?>
                                    <strong>Step 1:</strong> Download the sample CSV (adds new or existing students to this class).
                                <?php else: ?>
                                    <strong>Step 1:</strong> Download the sample CSV (matches existing student accounts by username or email).
                                <?php endif; ?>
                            </div>
                            <a href="<?= BASE_URL ?>/student_import_template.csv" download class="btn btn-outline-secondary btn-sm text-nowrap">
                                <i class="bi bi-download"></i> Template
                            </a>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="enroll_csv_file"><strong>Step 2:</strong> Choose your CSV file *</label>
                            <input type="file" class="form-control" id="enroll_csv_file" accept=".csv,text/csv">
                            <div class="form-text mt-1">
                                <strong>Required:</strong> <code>first_name</code>, <code>last_name</code>, <code>email</code>, <code>username</code><br>
                                <strong>Optional:</strong> <code>student_number</code>, <code>year_level</code>, <code>section</code>, <code>password</code> (default: <strong>123456</strong>)
                            </div>
                        </div>
                        <button type="button" class="btn btn-primary w-100" id="enrollCsvBtn" onclick="importClassCsv()">
                            <i class="bi bi-upload"></i> Import &amp; Enroll Students
                        </button>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-primary" id="saveEnrollmentsBtn" onclick="saveEnrollments()">
                    <i class="bi bi-check-circle"></i> Save Class List
                </button>
            </div>
        </div>
    </div>
</div>
