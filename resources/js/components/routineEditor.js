import Chart from "chart.js/auto";

let radarChartInstance = null;

export function routineEditor(
    initialState,
    muscleLabels,
    equipmentLabels,
    saveUrl,
    saveMethod,
    searchUrl,
    customUrl,
) {
    return {
        title: initialState.title,
        items: initialState.items,
        muscleLabels: muscleLabels,
        equipmentLabels: equipmentLabels,
        saveUrl: saveUrl,
        saveMethod: saveMethod,
        searchUrl: searchUrl,
        customUrl: customUrl,
        saving: false,
        saveNotice: "",
        openMenuUid: null,
        reorderMode: false,
        dragIndex: null,
        restModalIndex: null,
        pickerOpen: false,
        pickerTab: "all",
        replaceIndex: null,
        pickerQuery: "",
        pickerMuscle: "",
        pickerResults: [],
        customForm: {
            name: "",
            primary_muscle: "chest",
            equipment: "barbell",
        },
        gender:
            localStorage.getItem("body_gender") ||
            document.body.dataset.gender ||
            "male",
        bodyPaths: null,

        async init() {
            const res = await fetch("/data/body-paths.json");
            this.bodyPaths = await res.json();
            this.updateRadarChart();
            this.$watch("items", () => this.updateRadarChart(), {
                deep: true,
            });
            window.addEventListener("exercise-updated", (e) => {
                const u = e.detail;
                if (!u) return;
                for (const item of this.items) {
                    if (
                        item.exercise_type === u.exercise_type &&
                        Number(item.exercise_id) === Number(u.exercise_id)
                    ) {
                        item.name =
                            u.exercise_type === "custom"
                                ? `${u.name_ru} (моё)`
                                : u.name_ru;
                        item.preview_url = u.preview_url;
                        item.primary_muscle = u.primary_muscle;
                        item.secondary_muscles = u.secondary_muscles || [];
                    }
                }
            });
        },

        setGender(g) {
            this.gender = g;
            localStorage.setItem("body_gender", g);
        },

        muscleScores() {
            const scores = {};
            for (const item of this.items) {
                const n = item.sets.length;
                if (item.primary_muscle) {
                    scores[item.primary_muscle] =
                        (scores[item.primary_muscle] || 0) + n;
                }
                for (const s of item.secondary_muscles || []) {
                    scores[s] = (scores[s] || 0) + n * 0.5;
                }
            }
            return scores;
        },

        renderCombinedBody(side) {
            const d = this.bodyPaths
                ? this.bodyPaths[this.gender + "_" + side]
                : null;
            if (!d) return "";
            const scores = this.muscleScores();
            const max = Math.max(...Object.values(scores), 1);

            const html = d.parts
                .map((p) => {
                    let fill = "#3f3f46";
                    if (p.type === "hair") fill = "#27272a";
                    else if (p.type === "body") fill = "#52525b";
                    else {
                        const sc = Math.max(
                            ...p.muscles.map((m) => scores[m] || 0),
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
                                '" stroke="#18181b" stroke-width="2" />',
                        )
                        .join("");
                })
                .join("");
            return (
                '<svg viewBox="' +
                d.viewBox +
                '" style="width: 100%; height: 210px;">' +
                html +
                "</svg>"
            );
        },
        updateRadarChart() {
            const c = document.getElementById("muscleRadarChart");
            if (!c || typeof Chart === "undefined") return;
            const scores = this.muscleScores();
            const keys = Array.from(
                new Set([
                    ...Object.keys(scores).filter((k) => scores[k] > 0),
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
            const labels = keys.map((k) => this.muscleLabels[k] || k);
            const values = keys.map((k) => scores[k] || 0);
            if (radarChartInstance) {
                radarChartInstance.data.labels = labels;
                radarChartInstance.data.datasets[0].data = values;
                radarChartInstance.update();
                return;
            }
            radarChartInstance = new Chart(c, {
                type: "radar",
                data: {
                    labels: labels,
                    datasets: [
                        {
                            data: values,
                            backgroundColor: "rgba(56,189,248,.28)",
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
                            grid: {
                                color: "#2e2e32",
                            },
                            angleLines: {
                                color: "#2e2e32",
                            },
                            pointLabels: {
                                color: "#d4d4d8",
                                font: {
                                    size: 11,
                                },
                            },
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
        completedCount(item) {
            return item.sets.filter((s) => s.completed).length;
        },
        feelingLabel(v) {
            return (
                {
                    easy: "Легко",
                    normal: "Нормально",
                    hard: "Тяжело",
                }[v] || ""
            );
        },
        formatSeconds(s) {
            return Math.floor(s / 60) + ":" + String(s % 60).padStart(2, "0");
        },
        addSet(item) {
            const last = item.sets[item.sets.length - 1] || {
                weight: 20,
                reps: 10,
                duration: "01:00",
                distance: 1,
                completed: false,
            };
            item.sets.push({
                ...last,
                completed: false,
            });
        },
        removeSet(item, i) {
            if (item.sets.length > 1) item.sets.splice(i, 1);
        },
        fillField(item, sIdx, field, direction) {
            const src = item.sets[sIdx];
            if (!src) return;
            const start = direction === "up" ? 0 : sIdx + 1;
            const end = direction === "up" ? sIdx : item.sets.length;
            for (let i = start; i < end; i++) {
                item.sets[i][field] = src[field];
            }
        },
        duplicateItem(i) {
            const copy = JSON.parse(JSON.stringify(this.items[i]));
            copy.uid = crypto.randomUUID();
            this.items.splice(i + 1, 0, copy);
        },
        removeItem(i) {
            this.items.splice(i, 1);
        },
        moveItem(from, to) {
            if (
                from === null ||
                to < 0 ||
                to >= this.items.length ||
                from === to
            )
                return;
            const [m] = this.items.splice(from, 1);
            this.items.splice(to, 0, m);
            this.dragIndex = null;
        },
        async openPicker(idx = null) {
            this.replaceIndex = idx;
            this.pickerOpen = true;
            if (!this.pickerResults.length) await this.searchExercises();
        },
        async searchExercises() {
            const p = new URLSearchParams();
            if (this.pickerTab === "favorites") p.set("favorites", "1");
            if (this.pickerQuery) p.set("q", this.pickerQuery);
            if (this.pickerMuscle) p.set("muscle", this.pickerMuscle);
            const r = await fetch(this.searchUrl + "?" + p.toString(), {
                headers: { Accept: "application/json" },
            });
            this.pickerResults = await r.json();
        },
        selectExercise(ex) {
            const item = {
                uid: crypto.randomUUID(),
                exercise_type: ex.exercise_type,
                exercise_id: ex.exercise_id,
                name: ex.name,
                preview_url: ex.preview_url,
                primary_muscle: ex.primary_muscle,
                secondary_muscles: ex.secondary_muscles || [],
                metric_type:
                    ex.primary_muscle === "cardio"
                        ? "time_distance"
                        : "weight_reps",
                feeling: "",
                rest_seconds: 90,
                notes: "",
                sets: [
                    {
                        weight: 20,
                        reps: 10,
                        duration: "10:00",
                        distance: 1,
                        completed: false,
                    },
                ],
                expanded: true,
            };
            if (this.replaceIndex !== null) {
                item.sets = this.items[this.replaceIndex].sets;
                this.items.splice(this.replaceIndex, 1, item);
            } else {
                this.items.push(item);
            }
            this.pickerOpen = false;
        },
        async createCustomExercise() {
            if (!this.customForm.name.trim()) return;
            const r = await fetch(this.customUrl, {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    Accept: "application/json",
                    "X-CSRF-TOKEN": document.querySelector(
                        'meta[name="csrf-token"]',
                    ).content,
                },
                body: JSON.stringify(this.customForm),
            });
            if (r.ok) {
                this.customForm.name = "";
                this.selectExercise(await r.json());
            } else {
                window.dispatchEvent(
                    new CustomEvent("toast", {
                        detail: {
                            message: "Не удалось создать упражнение",
                            type: "error",
                        },
                    }),
                );
            }
        },
        async saveRoutine(startAfter = false) {
            if (!this.title.trim() || !this.items.length) {
                window.dispatchEvent(
                    new CustomEvent("toast", {
                        detail: {
                            message:
                                "Укажите название и добавьте хотя бы одно упражнение",
                            type: "error",
                        },
                    }),
                );
                return;
            }
            this.saving = true;
            this.saveNotice = "";
            const csrf = document.querySelector(
                'meta[name="csrf-token"]',
            ).content;

            try {
                const r = await fetch(this.saveUrl, {
                    method: this.saveMethod,
                    headers: {
                        "Content-Type": "application/json",
                        Accept: "application/json",
                        "X-CSRF-TOKEN": csrf,
                    },
                    body: JSON.stringify({
                        title: this.title,
                        items: this.items,
                    }),
                });
                if (!r.ok) {
                    window.dispatchEvent(
                        new CustomEvent("toast", {
                            detail: {
                                message: "Не удалось сохранить шаблон",
                                type: "error",
                            },
                        }),
                    );
                    return;
                }

                const d = await r.json();

                if (startAfter && d.start_url) {
                    const startRes = await fetch(d.start_url, {
                        method: "POST",
                        headers: {
                            Accept: "application/json",
                            "X-CSRF-TOKEN": csrf,
                        },
                    });
                    if (startRes.ok) {
                        const startData = await startRes.json();
                        window.location.href = startData.redirect_url;
                        return;
                    }
                }

                if (d.redirect_url) {
                    window.location.href = d.redirect_url;
                    return;
                }
            } finally {
                this.saving = false;
            }
        },
    };
}
