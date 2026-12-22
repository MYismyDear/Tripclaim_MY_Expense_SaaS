/**
 * TripClaim MY — Self-Hosted Lightweight Canvas Chart Renderer (CSP 'self' Safe)
 */
(function (global) {
    'use strict';

    const PALETTE = [
        '#0f766e', '#0284c7', '#d97706', '#059669',
        '#7c3aed', '#db2777', '#ea580c', '#475569'
    ];

    function renderBarChart(canvas, labels, values, title) {
        if (!canvas || !canvas.getContext) return;
        const ctx = canvas.getContext('2d');
        const width = canvas.clientWidth || 420;
        const height = 240;
        canvas.width = width;
        canvas.height = height;

        ctx.clearRect(0, 0, width, height);
        ctx.fillStyle = '#64748b';
        ctx.font = '12px sans-serif';

        if (!values || values.length === 0) {
            ctx.fillText('No expense data available yet.', 16, height / 2);
            return;
        }

        const padLeft = 48;
        const padRight = 16;
        const padTop = 24;
        const padBottom = 38;
        const chartW = Math.max(100, width - padLeft - padRight);
        const chartH = Math.max(80, height - padTop - padBottom);
        const maxVal = Math.max(1, ...values.map(Number));

        // Gridlines
        ctx.strokeStyle = '#e2e8f0';
        ctx.lineWidth = 1;
        for (let i = 0; i <= 4; i++) {
            const y = padTop + (chartH * i) / 4;
            ctx.beginPath();
            ctx.moveTo(padLeft, y);
            ctx.lineTo(width - padRight, y);
            ctx.stroke();
            const tickVal = Math.round(maxVal * (1 - i / 4));
            ctx.fillStyle = '#64748b';
            ctx.fillText(String(tickVal), 4, y + 4);
        }

        const barSlot = chartW / values.length;
        const barW = Math.max(12, Math.min(48, barSlot * 0.6));

        values.forEach((v, idx) => {
            const num = Number(v) || 0;
            const barH = (num / maxVal) * chartH;
            const x = padLeft + idx * barSlot + (barSlot - barW) / 2;
            const y = padTop + chartH - barH;

            ctx.fillStyle = PALETTE[idx % PALETTE.length];
            ctx.fillRect(x, y, barW, barH);

            ctx.fillStyle = '#334155';
            ctx.font = '11px sans-serif';
            const lbl = String(labels[idx] || '').slice(0, 10);
            ctx.fillText(lbl, x, height - 14);
        });
    }

    global.TripClaimCharts = { renderBarChart };
})(window);
