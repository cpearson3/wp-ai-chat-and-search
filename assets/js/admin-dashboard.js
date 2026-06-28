(function($) {
    'use strict';

    $(document).ready(function() {
        // Check if chart canvas exists
        const chartCanvas = document.getElementById('wp-ai-search-activity-chart');
        if (!chartCanvas) {
            return;
        }

        // Get activity data from PHP
        const activityData = window.wpAiSearchActivityData || [];
        
        if (activityData.length === 0) {
            return;
        }

        // Prepare data for the local canvas chart.
        const labels = activityData.map(item => {
            const date = new Date(item.date);
            return date.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
        });

        const totalRequests = activityData.map(item => item.total_requests);
        const successData = activityData.map(item => item.success);
        const errorsData = activityData.map(item => item.errors);
        const blockedData = activityData.map(item => item.blocked);

        const datasets = [
            { label: 'Total Requests', data: totalRequests, color: '#4A90E2' },
            { label: 'Success', data: successData, color: '#275c4d' },
            { label: 'Errors', data: errorsData, color: '#E74C3C' },
            { label: 'Blocked', data: blockedData, color: '#F39C12' }
        ];

        const ctx = chartCanvas.getContext('2d');

        function drawChart() {
            const parent = chartCanvas.parentElement;
            const width = Math.max(parent ? parent.clientWidth : chartCanvas.clientWidth, 320);
            const height = Math.max(parent ? parent.clientHeight : chartCanvas.clientHeight, 220);
            const dpr = window.devicePixelRatio || 1;

            chartCanvas.width = width * dpr;
            chartCanvas.height = height * dpr;
            chartCanvas.style.width = width + 'px';
            chartCanvas.style.height = height + 'px';
            ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
            ctx.clearRect(0, 0, width, height);

            const padding = { top: 20, right: 20, bottom: 42, left: 42 };
            const plotWidth = width - padding.left - padding.right;
            const plotHeight = height - padding.top - padding.bottom;
            const maxValue = Math.max(1, ...datasets.flatMap(dataset => dataset.data));

            ctx.strokeStyle = 'rgba(0, 0, 0, 0.08)';
            ctx.fillStyle = '#5f6b68';
            ctx.font = '11px sans-serif';
            ctx.textAlign = 'right';
            ctx.textBaseline = 'middle';

            for (let i = 0; i <= 4; i++) {
                const value = Math.round((maxValue / 4) * i);
                const y = padding.top + plotHeight - (plotHeight * i / 4);
                ctx.beginPath();
                ctx.moveTo(padding.left, y);
                ctx.lineTo(width - padding.right, y);
                ctx.stroke();
                ctx.fillText(String(value), padding.left - 8, y);
            }

            labels.forEach((label, index) => {
                if (index % Math.ceil(labels.length / 6) !== 0 && index !== labels.length - 1) {
                    return;
                }

                const x = padding.left + (labels.length === 1 ? 0 : (plotWidth * index / (labels.length - 1)));
                ctx.save();
                ctx.translate(x, height - padding.bottom + 14);
                ctx.rotate(-Math.PI / 5);
                ctx.textAlign = 'right';
                ctx.fillText(label, 0, 0);
                ctx.restore();
            });

            datasets.forEach((dataset) => {
                ctx.strokeStyle = dataset.color;
                ctx.lineWidth = 2;
                ctx.beginPath();

                dataset.data.forEach((value, index) => {
                    const x = padding.left + (dataset.data.length === 1 ? 0 : (plotWidth * index / (dataset.data.length - 1)));
                    const y = padding.top + plotHeight - ((value / maxValue) * plotHeight);

                    if (index === 0) {
                        ctx.moveTo(x, y);
                    } else {
                        ctx.lineTo(x, y);
                    }
                });

                ctx.stroke();
            });
        }

        drawChart();
        window.addEventListener('resize', drawChart);
    });

})(jQuery);
