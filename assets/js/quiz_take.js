/* ============================================
   Quiz Taking — Timer, AJAX Submit, Results
   ============================================ */

let quizData = null;
let currentQ = 0;
let userAnswers = {};
let timerInterval = null;
let timeLeft = 0;
let startTime = 0;
let currentResultId = null;

const TAKE_URL = `${BASE_URL}/ajax/student_quiz.php`;

function startQuiz(quizId, quizName, timeLimitMin) {
    // Show loading state first
    Swal.fire({
        title: 'Loading Quiz Info...',
        didOpen: () => { Swal.showLoading(); }
    });

    fetch(`${TAKE_URL}?action=get_info&id=${quizId}`)
        .then(parseJsonResponse)
        .then(data => {
            if (!data.success) { Swal.fire('Error', data.message, 'error'); return; }

            const q = data.quiz;
            const attempts = data.attempts || [];
            const allowed = q.attempts_allowed;
            const taken = attempts.length;
            const remaining = allowed - taken;
            const hasQuestions = (q.question_count || 0) > 0;

            let historyHtml = '';
            if (taken > 0) {
                historyHtml = `
                <div class="mb-3">
                    <div style="font-size:14px;font-weight:700;margin-bottom:8px;color:var(--text-muted)">Summary of your previous attempts</div>
                    <table class="table table-sm table-bordered" style="font-size:13px">
                        <thead class="bg-light">
                            <tr><th>State</th><th class="text-center">Grade / 100.00</th><th class="text-center">Review</th></tr>
                        </thead>
                        <tbody>
                            ${attempts.map((att) => {
                    const pct = att.total_questions > 0 ? (att.score / att.total_questions * 100).toFixed(2) : '0.00';
                    return `
                                    <tr>
                                        <td>Finished<br><small class="text-muted">${new Date(att.submitted_at).toLocaleString()}</small></td>
                                        <td class="text-center fw-bold">${pct}</td>
                                        <td class="text-center"><a href="javascript:void(0)" onclick="reviewAnswers(${att.id})" style="text-decoration:none">View</a></td>
                                    </tr>
                                `;
                }).join('')}
                        </tbody>
                    </table>
                    ${data.standing_score !== null ? `
                    <div class="mt-2 fw-bold" style="font-size:14px; color:#2563eb">
                        Standing for gradebook (${escHtml(data.policy_label || 'Highest attempt')}): ${Number(data.standing_score).toFixed(2)} / 100.00
                    </div>` : ''}
                </div>
            `;
            }

            const canStart = remaining > 0 && hasQuestions;
            const blockReason = !hasQuestions
                ? 'This quiz has no questions yet. Contact your instructor.'
                : (remaining <= 0 ? 'No more attempts allowed for this quiz.' : '');

            Swal.fire({
                title: `<div style="font-size:20px">${escHtml(q.title)}</div>`,
                html: `
                <div class="text-start">
                    <div class="mb-3 d-flex gap-4">
                        <div><small class="text-muted d-block">Attempts allowed:</small> <b>${allowed}</b></div>
                        <div><small class="text-muted d-block">Time limit:</small> <b>${q.time_limit} mins</b></div>
                    </div>
                    ${historyHtml}
                    ${!canStart && blockReason ? `<div class="alert alert-danger py-2" style="font-size:13px"><i class="bi bi-exclamation-triangle"></i> ${escHtml(blockReason)}</div>` : ''}
                </div>
            `,
                showCancelButton: true,
                confirmButtonColor: '#2563eb',
                confirmButtonText: canStart ? '<i class="bi bi-play-fill"></i> Attempt Quiz Now' : 'Close',
                showConfirmButton: canStart,
                cancelButtonText: canStart ? 'Cancel' : 'Back',
                width: '550px'
            }).then(result => {
                if (result.isConfirmed && canStart) {
                    // Now actually load questions and start
                    executeQuiz(quizId, quizName);
                }
            });
        })
        .catch(() => Swal.fire({ icon: 'error', title: 'Error', text: 'Could not load quiz information.' }));
}

function executeQuiz(quizId, quizName) {
    // Reset state
    quizData = null; currentQ = 0; userAnswers = {}; isSubmittingQuiz = false;
    document.getElementById('quizTakeTitle').textContent = quizName;
    document.getElementById('quizTakeBody').innerHTML = '<div class="text-center py-5"><span class="spinner-border text-primary"></span></div>';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('quizTakeModal')).show();

    fetch(`${TAKE_URL}?action=take&id=${quizId}`)
        .then(parseJsonResponse)
        .then(data => {
            if (!data.success) {
                bootstrap.Modal.getInstance(document.getElementById('quizTakeModal'))?.hide();
                Swal.fire('Error', data.message, 'error');
                return;
            }
            quizData = data.quiz;
            timeLeft = quizData.time_limit * 60;
            startTime = Date.now();
            startTimer();
            renderQuestion();
        })
        .catch(() => {
            bootstrap.Modal.getInstance(document.getElementById('quizTakeModal'))?.hide();
            Swal.fire({ icon: 'error', title: 'Error', text: 'Could not load quiz questions.' });
        });
}

function startTimer() {
    clearInterval(timerInterval);
    timeLeft = Math.max(1, Number(timeLeft) || 60);
    const badge = document.getElementById('timerBadge');
    const display = document.getElementById('timerDisplay');
    const updateDisplay = () => {
        const clamped = Math.max(0, timeLeft);
        const m = String(Math.floor(clamped / 60)).padStart(2, '0');
        const s = String(clamped % 60).padStart(2, '0');
        if (display) display.textContent = `${m}:${s}`;
        if (badge) badge.classList.toggle('urgent', clamped <= 60);
    };
    updateDisplay();
    timerInterval = setInterval(() => {
        timeLeft--;
        updateDisplay();
        if (timeLeft <= 0) { clearInterval(timerInterval); submitQuiz(true); }
    }, 1000);
}

function renderQuestion() {
    const q = quizData.questions[currentQ];
    const tot = quizData.questions.length;
    const pct = Math.round(((currentQ + 1) / tot) * 100);

    const optHtml = q.options.map((opt, i) => {
        const sel = userAnswers[q.id] === opt.id ? 'selected' : '';
        const letter = 'ABCD'[i] || String.fromCharCode(65 + i);
        return `<button class="option-btn ${sel}" onclick="selectOption(${q.id}, ${opt.id}, this)">
            <span class="option-letter">${letter}</span>
            ${escHtml(opt.option_text)}
        </button>`;
    }).join('');

    document.getElementById('quizTakeBody').innerHTML = `
        <div class="quiz-progress"><div class="quiz-progress-bar" style="width:${pct}%"></div></div>
        <div class="question-counter">Question ${currentQ + 1} of ${tot}</div>
        <div class="question-text">${escHtml(q.question_text)}</div>
        <div class="options-wrap">${optHtml}</div>
        <div class="quiz-nav mt-4">
            <button class="btn-outline" onclick="prevQuestion()" ${currentQ === 0 ? 'disabled' : ''}>
                <i class="bi bi-arrow-left"></i> Previous
            </button>
            ${currentQ < tot - 1
            ? `<button class="btn-primary" onclick="nextQuestion()">Next <i class="bi bi-arrow-right"></i></button>`
            : `<button class="btn-primary" onclick="submitQuiz(false)" style="background:#22c55e"><i class="bi bi-check-lg"></i> Submit Quiz</button>`
        }
        </div>
    `;
}

function selectOption(questionId, optionId, btn) {
    userAnswers[questionId] = optionId;
    btn.closest('.options-wrap').querySelectorAll('.option-btn').forEach(b => b.classList.remove('selected'));
    btn.classList.add('selected');
}

function nextQuestion() {
    if (currentQ < quizData.questions.length - 1) { currentQ++; renderQuestion(); }
}

function prevQuestion() {
    if (currentQ > 0) { currentQ--; renderQuestion(); }
}

/* ============================================================
   Event-Driven Programming Framework (Delegates & Events)
   Activity 3: DELEGATES & EVENTS
   ============================================================ */
class EventDispatcher {
    constructor() {
        this.listeners = {};
    }

    // Delegate / Event Listener Registration
    on(eventName, handler) {
        if (!this.listeners[eventName]) {
            this.listeners[eventName] = [];
        }
        this.listeners[eventName].push(handler);
    }

    // Trigger / Emit Event to all registered handlers
    emit(eventName, eventData) {
        console.group(`%c⚡ EVENT TRIGGERED: ${eventName}`, "color: #2563eb; font-size: 14px; font-weight: bold;");
        console.log("%cEvent Data Payload:", "color: #059669; font-weight: bold;", eventData);

        if (this.listeners[eventName]) {
            this.listeners[eventName].forEach((handler, index) => {
                const handlerName = handler.name || `Anonymous/Lambda Handler (Handler ${index + 1})`;
                console.log(`%c-> Executing Handler ${index + 1}: [${handlerName}]`, "color: #d97706; font-weight: bold;");
                handler(eventData);
            });
        }
        console.groupEnd();
    }
}

// Global Event Instance (Delegate Registry)
const QuizEventManager = new EventDispatcher();

// ============================================================
// EVENT HANDLERS / DELEGATES FOR 'quizSubmitted' EVENT
// ============================================================

// Handler 1: Displays the result modal window to the student
function handleShowResultModal(eventData) {
    console.log(`[Handler 1: Result Modal] Displaying test result modal for Quiz "${eventData.quizTitle}" - Score: ${eventData.score}/${eventData.totalQuestions}`);
    showResult(eventData.dataRaw);
}

function handleUpdateDashboardStats(eventData) {
    console.log(`[Handler 2: Dashboard Stats] Updating student standing grade. Final Score: ${eventData.percentage}% | Status: ${eventData.passed ? 'PASSED' : 'FAILED'}`);
    const standingEl = document.getElementById('studentStandingBadge');
    if (standingEl) {
        standingEl.textContent = `Latest Score: ${eventData.percentage}% (${eventData.passed ? 'Passed' : 'Failed'})`;
    }
}

function handleShowToastNotification(eventData) {
    console.log(`[Handler 3: Notification Toast] Displaying toast message: "Quiz Submitted (${eventData.percentage}%)"`);
    if (eventData.passed) {
        Swal.fire({
            toast: true,
            position: 'top-end',
            icon: 'success',
            title: `🎉 Congratulations! You scored ${eventData.percentage}%`,
            timer: 3500,
            showConfirmButton: false
        });
    } else {
        Swal.fire({
            toast: true,
            position: 'top-end',
            icon: 'info',
            title: `Quiz Submitted. Your score: ${eventData.percentage}%`,
            timer: 3500,
            showConfirmButton: false
        });
    }
}

// Register Handlers to 'quizSubmitted' Event
QuizEventManager.on('quizSubmitted', handleShowResultModal);
QuizEventManager.on('quizSubmitted', handleUpdateDashboardStats);
QuizEventManager.on('quizSubmitted', handleShowToastNotification);

QuizEventManager.on('quizSubmitted', (eventData) => {
    console.log(`[Lambda Handler] => Logged event: Student submitted "${eventData.quizTitle}" at ${eventData.submittedAt} with score ${eventData.score}/${eventData.totalQuestions} (${eventData.percentage}%)`);
});

let isSubmittingQuiz = false;

function submitQuiz(timeUp = false) {
    if (isSubmittingQuiz) return;
    const unanswered = quizData.questions.filter(q => !userAnswers[q.id]).length;

    const doSubmit = () => {
        if (isSubmittingQuiz) return;
        isSubmittingQuiz = true;
        clearInterval(timerInterval);
        const timeTaken = Math.round((Date.now() - startTime) / 1000);

        const fd = new FormData();
        fd.append('action', 'submit');
        fd.append('quiz_id', quizData.id);
        fd.append('time_taken', timeTaken);
        Object.entries(userAnswers).forEach(([qId, optId]) => fd.append(`answers[${qId}]`, optId));

        document.getElementById('quizTakeBody').innerHTML = '<div class="text-center py-5"><span class="spinner-border text-primary"></span><p class="mt-3 text-muted-sm">Calculating your score...</p></div>';

        fetch(TAKE_URL, { method: 'POST', body: fd })
            .then(parseJsonResponse)
            .then(data => {
                isSubmittingQuiz = false;
                if (!data.success) {
                    bootstrap.Modal.getInstance(document.getElementById('quizTakeModal'))?.hide();
                    Swal.fire('Error', data.message, 'error');
                    return;
                }
                bootstrap.Modal.getOrCreateInstance(document.getElementById('quizTakeModal')).hide();
                currentResultId = data.result_id;

                // --- DISPATCH EVENT: ONE EVENT -> MULTIPLE RESPONSES ---
                const eventData = {
                    quizId: quizData.id,
                    quizTitle: quizData.title,
                    score: data.score,
                    totalQuestions: data.total,
                    percentage: data.percentage,
                    passed: data.passed,
                    submittedAt: new Date().toLocaleTimeString(),
                    dataRaw: data
                };

                QuizEventManager.emit('quizSubmitted', eventData);
            })
            .catch(() => {
                isSubmittingQuiz = false;
                if (quizData) renderQuestion();
                Swal.fire({ icon: 'error', title: 'Error', text: 'Could not submit quiz. Your answers are preserved — please try again.' });
            });
    };

    if (timeUp) {
        if (typeof Swal !== 'undefined' && Swal.isVisible()) Swal.close();
        doSubmit();
    } else if (unanswered > 0) {
        Swal.fire({
            title: 'Unanswered Questions',
            html: `You have <b>${unanswered}</b> unanswered question(s). Submit anyway?`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#2563eb',
            confirmButtonText: 'Submit Anyway'
        }).then(r => { if (r.isConfirmed) doSubmit(); });
    } else {
        doSubmit();
    }
}

function showResult(data) {
    const passed = data.passed;
    const circle = document.getElementById('resultCircle');
    circle.className = `score-circle mb-2 ${passed ? '' : 'fail'}`;
    circle.innerHTML = `<i class="bi bi-${passed ? 'check-lg' : 'x-lg'}" style="font-size:48px"></i>`;
    document.getElementById('resultScore').textContent = `${data.score} / ${data.total}`;
    const st = document.getElementById('resultStatus');
    st.textContent = passed ? 'Passed' : 'Failed';
    st.className = `status-badge ${passed ? 'passed' : 'failed'}`;
    document.getElementById('viewAnswersBtn').onclick = () => reviewAnswers(currentResultId);

    const resModalEl = document.getElementById('resultModal');
    const resModal = bootstrap.Modal.getOrCreateInstance(resModalEl);
    resModalEl.addEventListener('hidden.bs.modal', () => {
        if (window.location.pathname.includes('/student/quizzes.php')) {
            location.reload();
        }
    }, { once: true });
    resModal.show();
}

function reviewAnswers(resultId) {
    fetch(`${TAKE_URL}?action=review&result_id=${resultId}`)
        .then(parseJsonResponse)
        .then(data => {
            if (!data.success) {
                Swal.fire('Error', data.message || 'Could not load answer review.', 'error');
                return;
            }
            const res = data.result;
            let html = `<div style="max-height:70vh;overflow-y:auto;padding:4px">`;
            res.answers.forEach((a, i) => {
                const correct = a.selected_option_id != null && a.selected_option_id == a.correct_option_id;
                html += `
            <div class="question-card mb-3" style="background:${correct ? '#f0fdf4' : '#fef2f2'};border-color:${correct ? '#86efac' : '#fca5a5'}">
                <div class="q-number">Question ${i + 1}</div>
                <div class="question-text" style="font-size:14px">${escHtml(a.question_text)}</div>
                <div class="mt-2">
                    <div style="font-size:13px;font-weight:600;color:${correct ? '#166534' : '#991b1b'}">
                        <i class="bi bi-${correct ? 'check-circle-fill' : 'x-circle-fill'}"></i>
                        Your answer: ${escHtml(a.selected_text || 'Not answered')}
                    </div>
                    ${!correct ? `<div style="font-size:13px;font-weight:600;color:#166534;margin-top:4px"><i class="bi bi-check-circle-fill"></i> Correct: ${escHtml(a.correct_text)}</div>` : ''}
                </div>
            </div>`;
            });
            html += '</div>';

            Swal.fire({
                title: `Review: ${escHtml(res.title)}`,
                html,
                width: '640px',
                confirmButtonText: 'Close',
                confirmButtonColor: '#2563eb'
            });
        })
        .catch(() => {
            Swal.fire('Error', 'Could not load answer review. Please try again.', 'error');
        });
}

if (typeof window.escHtml !== 'function') {
    window.escHtml = function (str) {
        return String(str ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    };
}

document.addEventListener('DOMContentLoaded', () => {
    const takeModalEl = document.getElementById('quizTakeModal');
    if (takeModalEl) {
        takeModalEl.addEventListener('hidden.bs.modal', () => {
            clearInterval(timerInterval);
            timerInterval = null;
        });
    }
});
