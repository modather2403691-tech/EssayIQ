(function () {
    'use strict';

    const rows = Array.from(document.querySelectorAll('#ai-essay-rows tr'));
    const search = document.getElementById('ai-search');
    const status = document.getElementById('ai-status');
    const reset = document.getElementById('ai-reset');
    const empty = document.getElementById('ai-empty');
    const count = document.getElementById('ai-result-count');

    function refreshRows() {
        const query = (search.value || '').trim().toLowerCase();
        const selectedStatus = status.value;
        let visible = 0;
        rows.forEach(function (row) {
            const matches = (!query || row.dataset.search.includes(query))
                && (selectedStatus === 'all' || row.dataset.status === selectedStatus);
            row.hidden = !matches;
            if (matches) visible += 1;
        });
        count.textContent = visible + (visible === 1 ? ' essay' : ' essays');
        empty.hidden = visible !== 0;
    }

    function renderOverview(row) {
        if (!row) return;
        let criteria;
        try {
            criteria = JSON.parse(row.dataset.criteria || '{}');
        } catch (error) {
            criteria = {};
        }
        document.getElementById('overview-title').textContent = row.dataset.title || '';
        document.getElementById('main').dataset.selectedSubmission = row.dataset.id || '';
        document.getElementById('overview-student').textContent = row.dataset.student || '';
        document.getElementById('overview-course').textContent = row.dataset.course || '—';
        document.getElementById('overview-assignment').textContent = row.dataset.assignment || '';
        document.getElementById('overview-date').textContent = row.dataset.date || '';

        const scoreElement = document.getElementById('overview-score');
        scoreElement.replaceChildren(document.createTextNode(row.dataset.grade || '—'));
        const maximum = document.createElement('small');
        maximum.textContent = '/' + (row.dataset.maxScore || '100');
        scoreElement.appendChild(maximum);
        document.getElementById('overview-letter').textContent = row.dataset.letter || '—';
        document.getElementById('overview-summary').textContent = row.dataset.summary || '';

        const confidence = row.dataset.confidence === '' ? Number.NaN : Number(row.dataset.confidence);
        const confidenceLabel = Number.isFinite(confidence) ? confidence + '%' : '—';
        document.getElementById('overview-confidence').textContent = confidenceLabel;
        document.querySelector('.ai-confidence b').style.width =
            Number.isFinite(confidence) ? Math.min(100, Math.max(0, confidence)) + '%' : '0%';

        const criteriaContainer = document.getElementById('overview-criteria');
        criteriaContainer.replaceChildren();
        Object.keys(criteria).forEach(function (name) {
            const item = criteria[name];
            const criterion = document.createElement('article');
            criterion.className = 'ai-rubric-item';
            const label = document.createElement('div');
            label.className = 'ai-rubric-label';
            const title = document.createElement('strong');
            title.textContent = name;
            const score = document.createElement('span');
            score.textContent = item[0] + '/' + item[1];
            label.append(title, score);
            const progress = document.createElement('div');
            progress.className = 'ai-progress';
            const bar = document.createElement('span');
            const maxScore = Number(item[1]) || 0;
            const grade = Number(item[0]) || 0;
            bar.style.width = maxScore > 0 ? Math.min(100, Math.max(0, grade / maxScore * 100)) + '%' : '0%';
            progress.appendChild(bar);
            const explanation = document.createElement('p');
            explanation.textContent = item[2] || '';
            criterion.append(label, progress, explanation);
            criteriaContainer.appendChild(criterion);
        });
        if (!Object.keys(criteria).length) {
            const message = document.createElement('p');
            message.className = 'ai-muted';
            message.textContent = 'No criterion breakdown has been saved for this submission.';
            criteriaContainer.appendChild(message);
        }

        const feedbackLink = document.getElementById('feedback-link');
        const explanationLink = document.getElementById('explanation-link');
        if (feedbackLink) feedbackLink.href = '/EssayIQ/ai/feedback.php?id=' + encodeURIComponent(row.dataset.id);
        if (explanationLink) explanationLink.href = '/EssayIQ/ai/explainable-grading.php?id=' + encodeURIComponent(row.dataset.id);
        const statusBadge = document.querySelector('#evaluation-title')?.parentElement?.nextElementSibling;
        if (statusBadge) {
            statusBadge.textContent = row.dataset.status === 'evaluated' ? 'Evaluated' : 'Awaiting evaluation';
            statusBadge.classList.toggle('ai-status-graded', row.dataset.status === 'evaluated');
        }
        renderReviewPanel(row);
    }

    function renderReviewPanel(row) {
        const panel = document.getElementById('gradingReviewPanel');
        if (!panel || !row) return;
        panel.dataset.selectedRun = row.dataset.runId || '0';
        const stateLabels = {
            pending_review: 'Awaiting human review',
            approved: 'Reviewed',
            changes_requested: 'Follow-up requested'
        };
        const status = row.dataset.reviewStatus || 'pending_review';
        const reviewStatus = document.getElementById('gradingReviewStatus');
        reviewStatus.textContent = stateLabels[status] || stateLabels.pending_review;
        reviewStatus.dataset.state = status;
        const noteBlock = document.getElementById('gradingReviewNote');
        const savedNote = row.dataset.reviewNote || '';
        noteBlock.hidden = savedNote === '';
        noteBlock.replaceChildren();
        if (savedNote) {
            const label = document.createElement('strong');
            label.textContent = 'Review note: ';
            noteBlock.append(label, document.createTextNode(savedNote));
        }
        const reviewer = row.dataset.reviewer || 'an administrator';
        const reviewedAt = row.dataset.reviewedAt ? new Date(row.dataset.reviewedAt.replace(' ', 'T')).toLocaleString() : '';
        document.getElementById('gradingReviewMeta').textContent = reviewedAt
            ? 'Last reviewed by ' + reviewer + ' on ' + reviewedAt + '.'
            : 'No administrator review has been recorded.';
        document.getElementById('gradingReviewInput').value = '';
        document.getElementById('gradingReviewMessage').textContent = '';
        const unavailable = !(Number(row.dataset.runId) > 0);
        document.getElementById('approveGradingReview').disabled = unavailable;
        document.getElementById('returnGradingReview').disabled = unavailable;
    }

    async function saveReviewDecision(decision) {
        const main = document.getElementById('main');
        const panel = document.getElementById('gradingReviewPanel');
        if (!panel || !(Number(panel.dataset.selectedRun) > 0)) return;
        const note = document.getElementById('gradingReviewInput').value.trim();
        const message = document.getElementById('gradingReviewMessage');
        if (decision === 'return' && !note) {
            message.textContent = 'Add a short note describing what needs follow-up.';
            document.getElementById('gradingReviewInput').focus();
            return;
        }
        if (!window.confirm(decision === 'approve'
            ? 'Record that you reviewed this AI recommendation? This will not change the student’s official grade.'
            : 'Request follow-up on this AI recommendation and save your note?')) return;

        const buttons = [document.getElementById('approveGradingReview'), document.getElementById('returnGradingReview')];
        buttons.forEach(button => { button.disabled = true; });
        message.textContent = 'Saving review decision…';
        try {
            const response = await fetch('/EssayIQ/admin/grading-review-actions.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    grading_run_id: panel.dataset.selectedRun,
                    decision: decision,
                    note: note,
                    csrf_token: main.dataset.adminReviewCsrf
                })
            });
            const result = await response.json();
            if (!response.ok || !result.ok) throw new Error(result.message || 'The review decision could not be saved.');
            window.location.reload();
        } catch (error) {
            message.textContent = error.message || 'The review decision could not be saved.';
            buttons.forEach(button => { button.disabled = false; });
        }
    }

    search.addEventListener('input', refreshRows);
    status.addEventListener('change', refreshRows);
    reset.addEventListener('click', function () {
        search.value = '';
        status.value = 'all';
        refreshRows();
        renderOverview(rows[0]);
    });
    document.querySelectorAll('[data-preview-id]').forEach(function (button) {
        button.addEventListener('click', function () {
            const row = document.querySelector('#ai-essay-rows tr[data-id="' + button.dataset.previewId + '"]');
            if (row) {
                renderOverview(row);
                document.getElementById('evaluation-title').scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        });
    });

    async function runReview(action) {
        const main = document.getElementById('main');
        const submissionId = main.dataset.selectedSubmission;
        if (!submissionId) return;
        const isRevision = action === 'revise';
        const confirmation = isRevision
            ? 'This sends the essay to Google Gemini to create and score an improved version. On Gemini Free Tier, Google may use submitted content to improve its products. Continue only if you have permission to share this essay. Continue?'
            : 'This sends the essay to Google Gemini for grading and feedback. On Gemini Free Tier, Google may use submitted content to improve its products. Continue only if you have permission to share this essay. Continue?';
        if (!window.confirm(confirmation)) return;

        const button = document.getElementById(isRevision ? 'revise-essay' : 'evaluate-essay');
        const originalLabel = button.textContent;
        button.disabled = true;
        button.textContent = 'Working…';
        try {
            const response = await fetch('/EssayIQ/ai/actions.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: action,
                    submission_id: submissionId,
                    csrf_token: main.dataset.aiCsrf
                })
            });
            const result = await response.json();
            if (!response.ok || !result.ok) throw new Error(result.message || 'The review could not be completed.');
            if (isRevision) {
                window.location.href = result.comparison_url;
                return;
            }
            window.location.reload();
        } catch (error) {
            window.alert(error.message || 'The review could not be completed.');
            button.disabled = false;
            button.textContent = originalLabel;
        }
    }

    const evaluateButton = document.getElementById('evaluate-essay');
    const reviseButton = document.getElementById('revise-essay');
    if (evaluateButton) evaluateButton.addEventListener('click', function () { runReview('evaluate'); });
    if (reviseButton) reviseButton.addEventListener('click', function () { runReview('revise'); });
    const approveReviewButton = document.getElementById('approveGradingReview');
    const returnReviewButton = document.getElementById('returnGradingReview');
    if (approveReviewButton) approveReviewButton.addEventListener('click', function () { saveReviewDecision('approve'); });
    if (returnReviewButton) returnReviewButton.addEventListener('click', function () { saveReviewDecision('return'); });

    renderReviewPanel(rows.find(row => row.dataset.id === document.getElementById('main').dataset.selectedSubmission) || rows[0]);
    refreshRows();
}());
