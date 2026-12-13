/* ============================================
   Quiz Builder — AJAX + Dynamic Questions
   ============================================ */

const AJAX_URL = `${BASE_URL}/ajax/quiz.php`;
let questionCount = 0;
const letters = ['A', 'B', 'C', 'D'];

function openCreateModal() {
    document.getElementById('quizForm').reset();
    document.getElementById('quiz_id').value = 0;
    document.getElementById('modalTitleText').textContent = 'Create New Quiz';
    document.getElementById('questionsContainer').innerHTML = '';
    const aiPanel = document.getElementById('aiGeneratorPanel');
    const aiSugg  = document.getElementById('aiSuggestionsContainer');
    const aiTopic = document.getElementById('aiTopic');
    if (aiPanel) aiPanel.style.display = 'none';
    if (aiSugg) { aiSugg.innerHTML = ''; aiSugg.style.display = 'none'; }
    if (aiTopic) aiTopic.value = '';
    aiQuizSuggestions = [];
    questionCount = 0;
    updateAllSectionsOption();
    addQuestion();
    bootstrap.Modal.getOrCreateInstance(document.getElementById('quizModal')).show();
}

function addQuestion(data = null) {
    questionCount++;
    const idx = questionCount - 1;
    const qId = `q_${Date.now()}_${idx}`;
    const dbQId = Number(data?.id || 0);

    const opts = data?.options || [
        { option_text: '', is_correct: 1 },
        { option_text: '', is_correct: 0 },
        { option_text: '', is_correct: 0 },
        { option_text: '', is_correct: 0 }
    ];

    let optionsHtml = opts.map((opt, i) => {
        const letter = letters[i] || String.fromCharCode(65 + i);
        return `
        <div class="option-row">
            <input type="hidden" name="questions[${idx}][option_ids][${i}]" value="${Number(opt.id || 0)}">
            <span style="width:24px;font-size:13px;font-weight:700;color:var(--text-muted)">${letter}</span>
            <input type="text" class="form-control form-control-sm" name="questions[${idx}][options][${i}]"
                   placeholder="Option ${letter}" value="${escHtml(opt.option_text)}" required>
            <label class="correct-radio d-flex align-items-center gap-1" title="Mark as correct">
                <input type="radio" name="questions[${idx}][correct]" value="${i}" ${opt.is_correct ? 'checked' : ''}>
                <small style="font-size:11px;font-weight:600;color:var(--success)">✓</small>
            </label>
        </div>
    `;
    }).join('');

    const html = `
    <div class="question-card" id="${qId}">
        <input type="hidden" name="questions[${idx}][id]" value="${dbQId}">
        <div class="q-number">Question ${document.querySelectorAll('.question-card').length + 1}</div>
        <button type="button" class="btn-icon del remove-q" onclick="removeQuestion('${qId}')" title="Remove">
            <i class="bi bi-x-lg" style="font-size:13px"></i>
        </button>
        <div class="mb-3">
            <input type="text" class="form-control" name="questions[${idx}][text]"
                   placeholder="Enter your question here..." value="${escHtml(data?.question_text || '')}" required>
        </div>
        <div class="options-list">${optionsHtml}</div>
    </div>`;

    document.getElementById('questionsContainer').insertAdjacentHTML('beforeend', html);
}

function renumberQuestions() {
    document.querySelectorAll('#questionsContainer .question-card .q-number').forEach((el, i) => {
        el.textContent = `Question ${i + 1}`;
    });
}

function removeQuestion(id) {
    const el = document.getElementById(id);
    if (!el || el.classList.contains('removing')) return;
    if (document.querySelectorAll('.question-card:not(.removing)').length <= 1) {
        showToast('warning', 'Quiz must have at least one question.');
        return;
    }
    el.classList.add('removing');
    el.style.transition = 'opacity .2s';
    el.style.opacity = '0';
    setTimeout(() => { el.remove(); renumberQuestions(); }, 200);
}

function saveQuiz() {
    const form = document.getElementById('quizForm');
    if (!form.checkValidity()) { form.reportValidity(); return; }

    const btn = document.getElementById('saveQuizBtn');
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Saving...';

    const formData = new FormData(form);
    formData.append('action', 'save');

    fetch(AJAX_URL, { method: 'POST', body: formData })
    .then(parseJsonResponse)
    .then(data => {
        btn.disabled = false;
        btn.innerHTML = '<i class="bi bi-check-lg"></i> Save Quiz';
        if (data.success) {
            const subjectId = document.getElementById('quizSubject')?.value;
            bootstrap.Modal.getInstance(document.getElementById('quizModal')).hide();
            const afterWeight = () => Swal.fire({ icon: 'success', title: 'Saved!', text: data.message, timer: 1800, showConfirmButton: false })
                .then(() => location.reload());
            if (typeof checkSubjectWeights === 'function' && subjectId) {
                checkSubjectWeights(subjectId).then(afterWeight);
            } else {
                afterWeight();
            }
        } else {
            Swal.fire({ icon: 'error', title: 'Error', text: data.message });
        }
    })
    .catch(() => {
        btn.disabled = false;
        btn.innerHTML = '<i class="bi bi-check-lg"></i> Save Quiz';
        Swal.fire({ icon: 'error', title: 'Error', text: 'Server connection failed.' });
    });
}

function resetAiPanel() {
    const aiPanel = document.getElementById('aiGeneratorPanel');
    const aiSugg  = document.getElementById('aiSuggestionsContainer');
    const aiTopic = document.getElementById('aiTopic');
    if (aiPanel) aiPanel.style.display = 'none';
    if (aiSugg) { aiSugg.innerHTML = ''; aiSugg.style.display = 'none'; }
    if (aiTopic) aiTopic.value = '';
    aiQuizSuggestions = [];
}

function editQuiz(id) {
    const form = document.getElementById('quizForm');
    if (form) form.reset();
    document.getElementById('quiz_id').value = 0;
    document.getElementById('modalTitleText').textContent = 'Edit Quiz';
    updateAllSectionsOption();
    document.getElementById('questionsContainer').innerHTML = '<div class="text-center py-4"><span class="spinner-border text-primary"></span></div>';
    resetAiPanel();
    questionCount = 0;
    const saveBtn = document.getElementById('saveQuizBtn');
    if (saveBtn) saveBtn.disabled = true;
    const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('quizModal'));
    modal.show();

    fetch(`${AJAX_URL}?action=get&id=${id}`)
    .then(parseJsonResponse)
    .then(data => {
        if (saveBtn) saveBtn.disabled = false;
        if (!data.success) {
            modal.hide();
            Swal.fire('Error', data.message, 'error');
            return;
        }
        const q = data.quiz;
        document.getElementById('quiz_id').value = q.id;
        updateAllSectionsOption();
        document.getElementById('quizTitle').value = q.title;
        document.getElementById('quizSubject').value = q.subject_id || '';
        document.getElementById('quizCategory').value = q.category;
        document.getElementById('quizTime').value = q.time_limit;
        document.getElementById('quizAttempts').value = q.attempts_allowed || 1;
        document.getElementById('quizDesc').value = q.description || '';
        document.getElementById('questionsContainer').innerHTML = '';

        if (q.questions.length === 0) { addQuestion(); }
        else { q.questions.forEach(question => addQuestion(question)); }
    })
    .catch(() => {
        if (saveBtn) saveBtn.disabled = false;
        document.getElementById('questionsContainer').innerHTML = '';
        modal.hide();
        Swal.fire('Error', 'Could not load quiz details. Please try again.', 'error');
    });
}

function toggleQuizActive(id, makeActive) {
    const fd = new FormData();
    fd.append('action', 'toggle_active');
    fd.append('id', id);
    fd.append('is_active', makeActive ? 1 : 0);
    fetch(AJAX_URL, { method: 'POST', body: fd })
            .then(parseJsonResponse)
    .then(data => {
        if (data.success) {
            Swal.fire({ icon: 'success', title: 'Updated', text: data.message, timer: 1200, showConfirmButton: false })
                .then(() => location.reload());
        } else {
            Swal.fire({ icon: 'error', title: 'Error', text: data.message });
        }
    })
    .catch(() => {
        Swal.fire({ icon: 'error', title: 'Error', text: 'Could not update quiz visibility. Please try again.' });
    });
}

function deleteQuiz(id, name) {
    Swal.fire({
        title: 'Are you sure?',
        text: `"${name}" will be permanently deleted.`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#ef4444',
        cancelButtonColor: '#64748b',
        confirmButtonText: 'Yes, delete it!'
    }).then(result => {
        if (result.isConfirmed) {
            const fd = new FormData();
            fd.append('action', 'delete');
            fd.append('id', id);
            fetch(AJAX_URL, { method: 'POST', body: fd })
            .then(parseJsonResponse)
            .then(data => {
                if (data.success) {
                    document.getElementById(`quiz-row-${id}`)?.remove();
                    if (window.teacherQuizTableCtrl) window.teacherQuizTableCtrl.refresh();
                    Swal.fire({ icon: 'success', title: 'Deleted!', text: data.message, timer: 1800, showConfirmButton: false });
                } else {
                    Swal.fire({ icon: 'error', title: 'Error', text: data.message });
                }
            })
            .catch(() => {
                Swal.fire({ icon: 'error', title: 'Error', text: 'Could not delete quiz. Please try again.' });
            });
        }
    });
}

if (typeof window.escHtml !== 'function') {
    window.escHtml = function (str) {
        return String(str ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#39;');
    };
}

// File Upload Logic for Quizzes
function handleFileUpload(event) {
    const file = event.target.files[0];
    if (!file) return;

    const reader = new FileReader();
    reader.onload = function(e) {
        const text = e.target.result;
        parseCSVAndAddQuestions(text);
        event.target.value = ''; // Reset input
    };
    reader.readAsText(file);
}

function parseCSVAndAddQuestions(csvText) {
    const lines = csvText.split(/\r?\n/);
    let addedCount = 0;
    
    // Clear existing empty questions if we are just starting
    const currentQuestions = document.querySelectorAll('.question-card');
    if (currentQuestions.length === 1) {
        const firstInput = currentQuestions[0].querySelector('input[name$="[text]"]');
        if (firstInput && firstInput.value.trim() === '') {
            document.getElementById('questionsContainer').innerHTML = '';
            questionCount = 0;
        }
    }

    lines.forEach(line => {
        if (!line.trim()) return;
        
        let parts = line.split(',');
        if (parts.length >= 6) {
            // Rejoin if question had commas (assuming the last 5 columns are the options and answer)
            const correctStr = parts.pop().trim();
            const opt4 = parts.pop().trim();
            const opt3 = parts.pop().trim();
            const opt2 = parts.pop().trim();
            const opt1 = parts.pop().trim();
            const questionText = parts.join(',').replace(/^"|"$/g, '').trim();
            if (!questionText) return;
            if (addedCount === 0 && /^question/i.test(questionText) && isNaN(parseInt(correctStr, 10))) {
                return; // Skip CSV header row
            }
            
            let correctIndex = parseInt(correctStr, 10) - 1; // 1-4 to 0-3
            if (isNaN(correctIndex) || correctIndex < 0 || correctIndex > 3) correctIndex = 0;

            addQuestion({
                question_text: questionText,
                options: [
                    { option_text: opt1.replace(/^"|"$/g, ''), is_correct: correctIndex === 0 ? 1 : 0 },
                    { option_text: opt2.replace(/^"|"$/g, ''), is_correct: correctIndex === 1 ? 1 : 0 },
                    { option_text: opt3.replace(/^"|"$/g, ''), is_correct: correctIndex === 2 ? 1 : 0 },
                    { option_text: opt4.replace(/^"|"$/g, ''), is_correct: correctIndex === 3 ? 1 : 0 }
                ]
            });
            addedCount++;
        }
    });

    if (addedCount > 0) {
        Swal.fire('Success', `Successfully imported ${addedCount} questions!`, 'success');
    } else {
        if (document.querySelectorAll('.question-card').length === 0) {
            addQuestion();
        }
        Swal.fire('Error', 'No valid questions found. Ensure format is: Question, Opt 1, Opt 2, Opt 3, Opt 4, CorrectIndex (1-4)', 'error');
    }
}

// Gemini AI Question Generator
let aiQuizSuggestions = [];

function toggleAiGenerator() {
    const panel = document.getElementById('aiGeneratorPanel');
    if (!panel) return;
    const isHidden = panel.style.display === 'none' || panel.style.display === '';
    panel.style.display = isHidden ? 'block' : 'none';
    if (isHidden) {
        document.getElementById('aiTopic')?.focus();
    }
}

function inferCategoryFromSubjectText(text) {
    const t = String(text || '').toLowerCase();
    if (/\b(sql|database|dbms|rdbms|mysql|postgres|nosql|normalization)\b/.test(t)) return 'Database';
    if (/\b(html|css|web|http|rest|api|frontend|backend|javascript|php|react)\b/.test(t)) return 'Web Development';
    if (/\b(network|tcp|ip|osi|routing|switching|subnet|dns|firewall|cyber|security|assurance)\b/.test(t)) return 'Networking';
    if (/\b(program|code|coding|java|python|c\+\+|oop|algorithm|data structure|integrative|event|computing|software)\b/.test(t)) return 'Programming';
    return 'General';
}

function updateAllSectionsOption() {
    const wrap = document.getElementById('applyAllSectionsWrap');
    const cb   = document.getElementById('applyAllSections');
    const lbl  = document.getElementById('applyAllSectionsLabel');
    const subj = document.getElementById('quizSubject');
    const qid  = Number(document.getElementById('quiz_id')?.value || 0);
    if (!wrap || !cb || !subj) return;

    const isEditing = qid > 0 || document.getElementById('modalTitleText')?.textContent === 'Edit Quiz';
    const opt = subj.options[subj.selectedIndex];
    const key = opt?.dataset?.subjectKey || '';
    const code = opt?.dataset?.subjectCode || '';
    if (isEditing || !subj.value || !key) {
        wrap.classList.add('d-none');
        cb.checked = false;
        return;
    }

    const siblings = Array.from(subj.options).filter(o =>
        o.value && o.value !== subj.value && o.dataset.subjectKey === key
    );
    if (siblings.length === 0) {
        wrap.classList.add('d-none');
        cb.checked = false;
        return;
    }

    const secNames = siblings.map(o => o.dataset.section || o.text).filter(Boolean);
    wrap.classList.remove('d-none');
    if (lbl) {
        lbl.textContent = `Also create for my other ${code} section${siblings.length > 1 ? 's' : ''}: ${secNames.join(', ')}`;
    }
}

function syncCategoryFromSubject() {
    updateAllSectionsOption();
    const subjEl = document.getElementById('quizSubject');
    const catEl  = document.getElementById('quizCategory');
    if (!subjEl || !catEl || !subjEl.value) return;
    if (catEl.value.trim() !== '') return;
    const label = subjEl.options[subjEl.selectedIndex]?.text || '';
    if (label) {
        catEl.value = inferCategoryFromSubjectText(label);
    }
}

function ensureAiSubjectSelected() {
    const subjEl = document.getElementById('quizSubject');
    if (subjEl && !subjEl.value && subjEl.options.length > 1) {
        subjEl.selectedIndex = 1;
        syncCategoryFromSubject();
    }
    return subjEl?.value || '';
}

function suggestQuizIdeas() {
    const subjectId = ensureAiSubjectSelected();
    const btn = document.getElementById('suggestQuizBtn');
    const container = document.getElementById('aiSuggestionsContainer');
    if (!btn || !container) return;

    const origHtml = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Suggesting...';

    const formData = new FormData();
    formData.append('action', 'suggest_quiz');
    formData.append('subject_id', subjectId);

    fetch(AJAX_URL, { method: 'POST', body: formData })
    .then(parseJsonResponse)
    .then(data => {
        btn.disabled = false;
        btn.innerHTML = origHtml;

        if (!data.success || !Array.isArray(data.suggestions)) {
            Swal.fire('AI Suggestions', data.message || 'Could not suggest quiz ideas.', 'error');
            return;
        }

        aiQuizSuggestions = data.suggestions;
        const pills = data.suggestions.map((s, idx) => `
            <button type="button" class="btn btn-sm btn-outline-primary text-start" onclick="applyQuizSuggestion(${idx})">
                <div class="fw-600">${escHtml(s.title)}</div>
                <div class="small text-muted">${escHtml(s.topic)} &middot; ${escHtml(s.category)}</div>
            </button>
        `).join('');

        container.innerHTML = `
            <div class="small text-muted mb-1">Suggested quizzes for <strong>${escHtml(data.subject_label || 'your subject')}</strong> (click one to fill):</div>
            <div class="d-flex flex-wrap gap-2">${pills}</div>
        `;
        container.style.display = 'block';
    })
    .catch(() => {
        btn.disabled = false;
        btn.innerHTML = origHtml;
        Swal.fire('Error', 'Network error while contacting Gemini API.', 'error');
    });
}

function applyQuizSuggestion(idx) {
    const s = aiQuizSuggestions[idx];
    if (!s) return;
    const titleEl = document.getElementById('quizTitle');
    const catEl   = document.getElementById('quizCategory');
    const descEl  = document.getElementById('quizDesc');
    const topicEl = document.getElementById('aiTopic');

    if (titleEl) titleEl.value = s.title || '';
    if (catEl && s.category) catEl.value = s.category;
    if (descEl) descEl.value = s.description || '';
    if (topicEl) topicEl.value = s.topic || '';

    document.querySelectorAll('#aiSuggestionsContainer button').forEach((b, i) => {
        b.classList.toggle('active', i === idx);
    });
    if (typeof showToast === 'function') {
        showToast('info', 'Suggestion applied! Click Generate to create questions.');
    }
}

function generateQuestionsWithAI() {
    const subjectId  = ensureAiSubjectSelected();
    const category   = document.getElementById('quizCategory')?.value || '';
    const topic      = (document.getElementById('aiTopic')?.value || '').trim();
    const amount     = document.getElementById('aiAmount')?.value || '5';
    const difficulty = document.getElementById('aiDifficulty')?.value || 'Medium';

    const btn = document.getElementById('generateAiBtn');
    const origHtml = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Generating...';

    const formData = new FormData();
    formData.append('action', 'generate_ai');
    formData.append('subject_id', subjectId);
    formData.append('category', category);
    formData.append('topic', topic);
    formData.append('amount', amount);
    formData.append('difficulty', difficulty);

    fetch(AJAX_URL, { method: 'POST', body: formData })
    .then(parseJsonResponse)
    .then(data => {
        btn.disabled = false;
        btn.innerHTML = origHtml;

        if (!data.success || !Array.isArray(data.questions)) {
            Swal.fire('AI Generator', data.message || 'Could not generate questions.', 'error');
            return;
        }

        // Auto-fill quiz title, category, and description if still empty
        const titleEl = document.getElementById('quizTitle');
        const catEl   = document.getElementById('quizCategory');
        const descEl  = document.getElementById('quizDesc');
        if (titleEl && !titleEl.value.trim() && data.suggested_title) {
            titleEl.value = data.suggested_title;
        }
        if (catEl && !catEl.value && data.suggested_category) {
            catEl.value = data.suggested_category;
        }
        if (descEl && !descEl.value.trim() && data.suggested_description) {
            descEl.value = data.suggested_description;
        }

        // Replace single blank starter question if untouched
        const currentQuestions = document.querySelectorAll('.question-card');
        if (currentQuestions.length === 1) {
            const firstInput = currentQuestions[0].querySelector('input[name$="[text]"]');
            if (firstInput && firstInput.value.trim() === '') {
                document.getElementById('questionsContainer').innerHTML = '';
                questionCount = 0;
            }
        }

        data.questions.forEach(q => addQuestion(q));
        toggleAiGenerator();
        Swal.fire('Generated!', data.message || `Added ${data.questions.length} AI-generated questions.`, 'success');
    })
    .catch(() => {
        btn.disabled = false;
        btn.innerHTML = origHtml;
        Swal.fire('Error', 'Network error while contacting Gemini API.', 'error');
    });
}

// Init combined filters + pagination on teacher/quizzes.php
document.addEventListener('DOMContentLoaded', () => {
    if (document.getElementById('quizTableBody') && typeof initTableControls === 'function') {
        window.teacherQuizTableCtrl = initTableControls({
            tbodyId: 'quizTableBody',
            searchId: 'quizSearch',
            resetId: 'quizResetFilter',
            perPage: 10,
            filters: [
                { id: 'quizClassFilter', colIndex: 0 },
                { id: 'categoryFilter', colIndex: 1 },
                { id: 'quizStatusFilter', colIndex: 4 }
            ]
        });
    }
    document.getElementById('quizSubject')?.addEventListener('change', syncCategoryFromSubject);
});
