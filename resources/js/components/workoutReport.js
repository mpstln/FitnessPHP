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
            const keys = Object.keys(this.scores);
            if (!keys.length) return;
            new Chart(c, {
                type: "radar",
                data: {
                    labels: keys.map((k) => this.muscleLabels[k] || k),
                    datasets: [
                        {
                            data: keys.map((k) => this.scores[k]),
                            backgroundColor: "rgba(37,99,235,.22)",
                            borderColor: "#2563eb",
                            borderWidth: 2,
                        },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        r: {
                            beginAtZero: true,
                            ticks: {
                                display: false,
                            },
                        },
                    },
                    plugins: {
                        legend: {
                            display: false,
                        },
                    },
                },
            });
        },
    };
}
