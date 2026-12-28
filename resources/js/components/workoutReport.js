import Chart from "chart.js/auto";

export function workoutReport(scores, muscleLabels) {
    return {
        scores: scores,
        muscleLabels: muscleLabels,
        bodyPaths: null,
        gender:
            localStorage.getItem("body_gender") ||
            document.body.dataset.gender ||
            "male",

        async init() {
            const res = await fetch("/data/body-paths.json");
            this.bodyPaths = await res.json();
            this.renderChart();
        },

        renderBody(side) {
            const d = this.bodyPaths
                ? this.bodyPaths[this.gender + "_" + side]
                : null;
            if (!d) return "";
            const max = Math.max(...Object.values(this.scores), 1);
            const html = d.parts
                .map((p) => {
                    let fill = "#4b5563";
                    if (p.type === "hair") fill = "#1f2937";
                    else if (p.type === "body") fill = "#374151";
                    else {
                        const sc = Math.max(
                            ...p.muscles.map((m) => this.scores[m] || 0),
                            0,
                        );
                        if (sc > 0) {
                            const r = sc / max;
                            fill =
                                r >= 0.65
                                    ? "#0984e3"
                                    : r >= 0.3
                                      ? "#38bdf8"
                                      : "#7dd3fc";
                        }
                    }
                    return p.paths
                        .map(
                            (path) =>
                                '<path d="' +
                                path +
                                '" fill="' +
                                fill +
                                '" stroke="#181c23" stroke-width="2" />',
                        )
                        .join("");
                })
                .join("");
            return (
                '<svg viewBox="' +
                d.viewBox +
                '" style="width:100%;height:190px">' +
                html +
                "</svg>"
            );
        },

        renderChart() {
            const c = document.getElementById("reportRadarChart");
            if (!c || typeof Chart === "undefined") return;
            const activeKeys = Object.keys(this.scores).filter(
                (k) => this.scores[k] > 0,
            );
            if (!activeKeys.length) return;

            const keys = Array.from(
                new Set([
                    ...activeKeys,
                    "chest",
                    "lats",
                    "shoulders",
                    "biceps",
                    "triceps",
                    "abs",
                    "quads",
                    "glutes",
                ]),
            ).slice(0, 8);

            new Chart(c, {
                type: "radar",
                data: {
                    labels: keys.map((k) => this.muscleLabels[k] || k),
                    datasets: [
                        {
                            data: keys.map((k) => this.scores[k] || 0),
                            backgroundColor: "rgba(56, 189, 248, 0.25)",
                            borderColor: "#38bdf8",
                            borderWidth: 2,
                            pointBackgroundColor: "#4ade80",
                        },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        r: {
                            beginAtZero: true,
                            grid: { color: "#262c36" },
                            angleLines: { color: "#262c36" },
                            pointLabels: {
                                color: "#9ca3af",
                                font: { size: 11 },
                            },
                            ticks: { display: false },
                        },
                    },
                    plugins: { legend: { display: false } },
                },
            });
        },
    };
}
