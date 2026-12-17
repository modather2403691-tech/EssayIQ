const dataElement = document.getElementById('activityLogsData');
const activityLogs = dataElement ? JSON.parse(dataElement.textContent || '[]') : [];
const logSearch = document.getElementById('logSearch');
const severityFilter = document.getElementById('severityFilter');
const logBody = document.querySelector('#activityLogsTable tbody');
const noLogsMessage = document.getElementById('noLogsMessage');

function addCell(row, value) {
    const cell = document.createElement('td');
    cell.textContent = String(value ?? '');
    row.appendChild(cell);
}

function renderLogs() {
    document.getElementById('logTotal').textContent = activityLogs.length;
    for (const [severity, id] of [['Info', 'logInfo'], ['Warning', 'logWarning'], ['Critical', 'logCritical']]) {
        document.getElementById(id).textContent = activityLogs.filter(log => log.severity === severity).length;
    }

    const query = logSearch.value.toLowerCase().trim();
    const severity = severityFilter.value;
    const filtered = activityLogs.filter(log =>
        (severity === 'All' || log.severity === severity) &&
        [log.id, log.admin, log.action, log.target, log.date, log.details]
            .join(' ').toLowerCase().includes(query)
    );

    logBody.replaceChildren();
    filtered.forEach(log => {
        const row = document.createElement('tr');
        addCell(row, log.id);
        addCell(row, log.admin);
        addCell(row, log.action);
        addCell(row, log.target);
        addCell(row, log.date);
        const severityCell = document.createElement('td');
        const badge = document.createElement('span');
        badge.className = 'ieg-badge ' + (log.severity === 'Warning' ? 'ieg-badge-warning' : 'ieg-badge-success');
        badge.textContent = log.severity;
        severityCell.appendChild(badge);
        row.appendChild(severityCell);
        addCell(row, log.details);
        logBody.appendChild(row);
    });
    noLogsMessage.hidden = filtered.length !== 0;
}

logSearch.addEventListener('input', renderLogs);
severityFilter.addEventListener('change', renderLogs);
document.getElementById('resetLogFilters').addEventListener('click', () => {
    logSearch.value = '';
    severityFilter.value = 'All';
    renderLogs();
});
renderLogs();
