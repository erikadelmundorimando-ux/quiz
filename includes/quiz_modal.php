<?php // includes/quiz_modal.php 
// Fetch subjects for dropdown
$uid = (int) $_SESSION['user_id'];
$subj_res = mysqli_query($conn, "
    SELECT s.id, s.subject_code, s.subject_name, sec.section_code, s.semester, s.school_year
    FROM subjects s
    LEFT JOIN sections sec ON sec.id = s.section_id
    WHERE s.teacher_id = $uid
    ORDER BY s.subject_code ASC, sec.section_code ASC, s.subject_name ASC
");
$teacher_subjects = [];
while($s_row = mysqli_fetch_assoc($subj_res)){
    $teacher_subjects[] = $s_row;
}
?>
<!-- ── Create/Edit Quiz Modal ── -->
<div class="modal fade" id="quizModal" tabindex="-1" aria-labelledby="quizModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="quizModalLabel"><i class="bi bi-journal-text me-2 text-primary"></i><span id="modalTitleText">Create New Quiz</span></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <form id="quizForm">
          <input type="hidden" id="quiz_id" name="id" value="0">

          <div class="row g-3 mb-4">
            <div class="col-md-6">
              <label class="form-label">Quiz Title *</label>
              <input type="text" class="form-control" id="quizTitle" name="title" placeholder="e.g. JavaScript Basics" required>
            </div>
            <div class="col-md-6">
              <label class="form-label">Subject *</label>
              <select class="form-select" id="quizSubject" name="subject_id" required>
                <option value="">Select Subject...</option>
                <?php foreach($teacher_subjects as $s):
                  $sKey = strtoupper(trim((string) $s['subject_code'])) . '|' . (string) ($s['semester'] ?? '') . '|' . (string) ($s['school_year'] ?? '');
                ?>
                <option value="<?= (int) $s['id'] ?>"
                        data-subject-key="<?= htmlspecialchars($sKey, ENT_QUOTES, 'UTF-8') ?>"
                        data-subject-code="<?= htmlspecialchars((string) $s['subject_code'], ENT_QUOTES, 'UTF-8') ?>"
                        data-section="<?= htmlspecialchars((string) ($s['section_code'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                  <?= htmlspecialchars($s['subject_code'] . ' - ' . $s['subject_name'] . (!empty($s['section_code']) ? ' (' . $s['section_code'] . ')' : '')) ?>
                </option>
                <?php endforeach; ?>
              </select>
              <div class="form-check mt-2 d-none" id="applyAllSectionsWrap">
                <input class="form-check-input" type="checkbox" id="applyAllSections" name="apply_all_sections" value="1">
                <label class="form-check-label small text-primary fw-600" for="applyAllSections" id="applyAllSectionsLabel">
                  Also create for all my other sections of this subject
                </label>
              </div>
            </div>
            <div class="col-md-6">
              <label class="form-label">Category *</label>
              <input type="text" class="form-control" id="quizCategory" name="category" placeholder="e.g. Midterm, Chapter 1, Programming..." maxlength="80" required>
            </div>
            <div class="col-md-3">
              <label class="form-label">Time (min)</label>
              <input type="number" class="form-control" id="quizTime" name="time_limit" value="15" min="1" max="180">
            </div>
            <div class="col-md-3">
              <label class="form-label">Attempts</label>
              <input type="number" class="form-control" id="quizAttempts" name="attempts_allowed" value="1" min="1" max="10">
            </div>
            <div class="col-12">
              <label class="form-label">Description</label>
              <textarea class="form-control" name="description" id="quizDesc" rows="2" placeholder="Brief description..."></textarea>
            </div>
          </div>

          <div class="d-flex align-items-center justify-content-between mb-3">
            <h6 class="fw-700 mb-0"><i class="bi bi-list-ol me-1 text-primary"></i> Questions</h6>
            <div>
              <input type="file" id="quizFileUpload" accept=".csv,.txt" style="display:none;" onchange="handleFileUpload(event)">
              <button type="button" class="btn-outline btn-sm me-2" onclick="toggleAiGenerator()" title="Generate subject-aligned questions using Gemini AI">
                <i class="bi bi-stars"></i> Generate with AI
              </button>
              <button type="button" class="btn-outline btn-sm me-2" onclick="document.getElementById('quizFileUpload').click()" title="Format: Question, Opt 1, Opt 2, Opt 3, Opt 4, CorrectIndex (1-4)">
                <i class="bi bi-upload"></i> Upload Materials
              </button>
              <button type="button" class="btn-primary btn-sm" onclick="addQuestion()">
                <i class="bi bi-plus-lg"></i> Add Question
              </button>
            </div>
          </div>

          <div id="aiGeneratorPanel" class="card border-primary-subtle bg-light mb-3" style="display:none;">
            <div class="card-body py-3">
              <div class="d-flex align-items-center justify-content-between mb-2">
                <span class="fw-700 text-primary small"><i class="bi bi-stars me-1"></i> Gemini AI Quiz Assistant (based on selected Subject)</span>
                <div class="d-flex align-items-center gap-2">
                  <button type="button" class="btn-outline btn-sm py-0 px-2" id="suggestQuizBtn" onclick="suggestQuizIdeas()">
                    <i class="bi bi-lightbulb"></i> Suggest Quiz Ideas
                  </button>
                  <button type="button" class="btn-close btn-sm" onclick="toggleAiGenerator()"></button>
                </div>
              </div>
              <div id="aiSuggestionsContainer" class="mb-2" style="display:none;"></div>
              <div class="row g-2 align-items-end">
                <div class="col-md-5">
                  <label class="form-label small mb-1">Topic / Lesson <span class="text-muted">(optional)</span></label>
                  <input type="text" class="form-control form-control-sm" id="aiTopic" placeholder="Leave blank to auto-pick">
                </div>
                <div class="col-md-2">
                  <label class="form-label small mb-1">Count</label>
                  <select class="form-select form-select-sm" id="aiAmount">
                    <option value="3">3</option>
                    <option value="5" selected>5</option>
                    <option value="10">10</option>
                    <option value="15">15</option>
                  </select>
                </div>
                <div class="col-md-3">
                  <label class="form-label small mb-1">Difficulty</label>
                  <select class="form-select form-select-sm" id="aiDifficulty">
                    <option value="Easy">Easy</option>
                    <option value="Medium" selected>Medium</option>
                    <option value="Hard">Hard</option>
                  </select>
                </div>
                <div class="col-md-2">
                  <button type="button" class="btn-primary btn-sm w-100" id="generateAiBtn" onclick="generateQuestionsWithAI()">
                    <i class="bi bi-magic"></i> Generate
                  </button>
                </div>
              </div>
            </div>
          </div>

          <div id="questionsContainer"></div>
        </form>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn-outline" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn-primary" id="saveQuizBtn" onclick="saveQuiz()">
          <i class="bi bi-check-lg"></i> Save Quiz
        </button>
      </div>
    </div>
  </div>
</div>
