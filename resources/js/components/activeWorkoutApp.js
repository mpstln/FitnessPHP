export function activeWorkoutApp(
    workoutId,
    initialItems,
    startedAtTs,
    updatedAtTs,
    muscleLabels,
    equipmentLabels,
    syncUrl,
    finishUrl,
    searchUrl,
    customUrl,
) {
    const storageKey = "wk_state_" + workoutId;
    const saved = JSON.parse(localStorage.getItem(storageKey) || "null");
    const startItems =
        saved && saved.updatedAtMs > updatedAtTs * 1000
            ? saved.items
            : initialItems;

    return {
        workoutId,
        storageKey,
        items: startItems,
        startedAtTs: startedAtTs,
        lastUpdatedTs: updatedAtTs,
        muscleLabels,
        equipmentLabels,
        syncUrl,
        finishUrl,
        searchUrl,
        customUrl,
        elapsedSeconds: Math.max(
            0,
            Math.floor(Date.now() / 1000) - startedAtTs,
        ),
        syncing: false,
        offlinePending: Boolean(saved && saved.dirty),
        finishModalOpen: false,
        finishing: false,
        updateRoutine: true,
        openMenuUid: null,
        reorderMode: false,
        dragIndex: null,
        restModalIndex: null,
        pickerOpen: false,
        replaceIndex: null,
        pickerQuery: "",
        pickerMuscle: "",
        pickerResults: [],
        pickerTab: "all",
        customForm: {
            name: "",
            primary_muscle: "chest",
            equipment: "barbell",
        },
        exTimer: {
            uid: null,
            setIdx: -1,
            status: "idle",
            endsAt: 0,
            remaining: 0,
            interval: null,
        },
        restTimer: {
            active: false,
            endsAt: 0,
            remaining: 0,
            interval: null,
        },

        init() {
            // Восстанавливаем таймер подхода (идущий или на паузе) при возврате со сторонней вкладки
            if (saved && saved.exTimer && saved.exTimer.uid) {
                const t = saved.exTimer;
                if (t.status === "paused" && t.remaining > 0) {
                    this.exTimer = {
                        uid: t.uid,
                        setIdx: t.setIdx,
                        status: "paused",
                        endsAt: 0,
                        remaining: t.remaining,
                        interval: null,
                    };
                } else if (t.status === "running") {
                    const left = Math.ceil((t.endsAt - Date.now()) / 1000);
                    if (left > 0) {
                        this.runExerciseTimer(t.uid, t.setIdx, t.endsAt);
                    } else {
                        // Время подхода истекло, пока пользователь был на другой вкладке
                        const item = this.items.find((i) => i.uid === t.uid);
                        if (item) {
                            this.completeTimedSet(item, t.setIdx, t.endsAt);
                        }
                    }
                }
            }

            // Восстанавливаем активный таймер отдыха
            if (saved && saved.restEndsAt && saved.restEndsAt > Date.now()) {
                this.startRestUntil(saved.restEndsAt);
            }

            setInterval(() => {
                this.elapsedSeconds = Math.max(
                    0,
                    Math.floor(Date.now() / 1000) - this.startedAtTs,
                );
            }, 1000);

            window.addEventListener("online", () => {
                if (this.offlinePending) this.pushSync();
            });

            setInterval(() => {
                if (this.offlinePending) {
                    this.pushSync();
                } else {
                    this.pullSync();
                }
            }, 6000);
        },

        saveLocal(dirty = true) {
            if (dirty) this.offlinePending = true;
            localStorage.setItem(
                this.storageKey,
                JSON.stringify({
                    items: this.items,
                    updatedAtMs: Date.now(),
                    dirty: this.offlinePending,
                    restEndsAt: this.restTimer.active
                        ? this.restTimer.endsAt
                        : null,
                    exTimer: this.exTimer.uid
                        ? {
                              uid: this.exTimer.uid,
                              setIdx: this.exTimer.setIdx,
                              status: this.exTimer.status,
                              endsAt: this.exTimer.endsAt,
                              remaining: this.exTimer.remaining,
                          }
                        : null,
                }),
            );
        },

        formatDuration(sec) {
            const h = Math.floor(sec / 3600),
                m = Math.floor((sec % 3600) / 60),
                s = sec % 60;
            return h > 0
                ? h +
                      ":" +
                      String(m).padStart(2, "0") +
                      ":" +
                      String(s).padStart(2, "0")
                : String(m).padStart(2, "0") + ":" + String(s).padStart(2, "0");
        },

        parseDurationToSeconds(str) {
            const [min, sec] = String(str || "01:00")
                .split(":")
                .map(Number);
            return !isNaN(min) && !isNaN(sec)
                ? min * 60 + sec
                : Number(min) || 60;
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

        beep() {
            try {
                const ctx = new (
                        window.AudioContext || window.webkitAudioContext
                    )(),
                    osc = ctx.createOscillator();
                osc.frequency.value = 880;
                osc.connect(ctx.destination);
                osc.start();
                setTimeout(() => {
                    osc.stop();
                    ctx.close();
                }, 250);
            } catch (e) {}
        },

        toggleExerciseTimer(item) {
            // 1. Если таймер этого упражнения сейчас идёт -> ставим на паузу
            if (
                this.exTimer.uid === item.uid &&
                this.exTimer.status === "running"
            ) {
                clearInterval(this.exTimer.interval);
                const left = Math.max(
                    1,
                    Math.ceil((this.exTimer.endsAt - Date.now()) / 1000),
                );
                this.exTimer.status = "paused";
                this.exTimer.remaining = left;
                this.exTimer.endsAt = 0;
                this.exTimer.interval = null;
                this.saveLocal(false);
                return;
            }

            // 2. Если этот таймер на паузе -> продолжаем с того же места
            if (
                this.exTimer.uid === item.uid &&
                this.exTimer.status === "paused"
            ) {
                const endsAt = Date.now() + this.exTimer.remaining * 1000;
                this.runExerciseTimer(item.uid, this.exTimer.setIdx, endsAt);
                return;
            }

            // 3. Новый запуск таймера для первого невыполненного подхода
            clearInterval(this.exTimer.interval);
            const nextSetIdx = item.sets.findIndex((s) => !s.completed);
            const targetIdx = nextSetIdx !== -1 ? nextSetIdx : 0;
            const targetSet = item.sets[targetIdx];
            const totalSec = this.parseDurationToSeconds(targetSet?.duration);
            item.expanded = true;

            this.runExerciseTimer(
                item.uid,
                targetIdx,
                Date.now() + totalSec * 1000,
            );
        },

        runExerciseTimer(uid, setIdx, endsAt) {
            clearInterval(this.exTimer.interval);
            const initialLeft = Math.max(
                1,
                Math.ceil((endsAt - Date.now()) / 1000),
            );

            this.exTimer = {
                uid: uid,
                setIdx: setIdx,
                status: "running",
                endsAt: endsAt,
                remaining: initialLeft,
                interval: setInterval(() => {
                    const left = Math.ceil(
                        (this.exTimer.endsAt - Date.now()) / 1000,
                    );
                    if (left > 0) {
                        this.exTimer.remaining = left;
                        return;
                    }
                    const currentItem = this.items.find((i) => i.uid === uid);
                    if (currentItem) {
                        this.completeTimedSet(currentItem, setIdx, Date.now());
                    }
                }, 500),
            };
            this.saveLocal(false);
        },

        completeTimedSet(item, setIdx, finishedAtMs) {
            clearInterval(this.exTimer.interval);
            this.exTimer = {
                uid: null,
                setIdx: -1,
                status: "idle",
                endsAt: 0,
                remaining: 0,
                interval: null,
            };
            this.beep();

            if (item.sets[setIdx]) {
                item.sets[setIdx].completed = true;
            }
            this.pushSync();

            if (item.rest_seconds > 0) {
                const restEndsAt = finishedAtMs + item.rest_seconds * 1000;
                if (restEndsAt > Date.now()) {
                    this.startRestUntil(restEndsAt);
                }
            }
        },

        resetExerciseTimer() {
            clearInterval(this.exTimer.interval);
            this.exTimer = {
                uid: null,
                setIdx: -1,
                status: "idle",
                endsAt: 0,
                remaining: 0,
                interval: null,
            };
            this.saveLocal(false);
        },
        toggleSet(item, sIdx) {
            item.sets[sIdx].completed = !item.sets[sIdx].completed;
            if (item.sets[sIdx].completed && item.rest_seconds > 0) {
                this.startRest(item.rest_seconds);
            }
            this.pushSync();
        },
        addSet(item) {
            const last = item.sets.at(-1) || {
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
            this.pushSync();
        },
        removeSet(item, i) {
            if (item.sets.length > 1) {
                item.sets.splice(i, 1);
                this.pushSync();
            }
        },
        fillField(item, sIdx, field, direction) {
            const src = item.sets[sIdx];
            if (!src) return;
            const start = direction === "up" ? 0 : sIdx + 1;
            const end = direction === "up" ? sIdx : item.sets.length;
            for (let i = start; i < end; i++) {
                item.sets[i][field] = src[field];
            }
            this.pushSync();
        },
        duplicateItem(i) {
            const c = JSON.parse(JSON.stringify(this.items[i]));
            c.uid = crypto.randomUUID();
            this.items.splice(i + 1, 0, c);
            this.pushSync();
        },
        removeItem(i) {
            if (this.exTimer.uid === this.items[i]?.uid) {
                this.resetExerciseTimer();
            }
            this.items.splice(i, 1);
            this.pushSync();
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
            this.pushSync();
        },
        async openPicker(idx = null) {
            this.replaceIndex = idx;
            this.pickerOpen = true;
            if (!this.pickerResults.length) {
                await this.searchExercises();
            }
        },
        async searchExercises() {
            const p = new URLSearchParams();
            if (this.pickerTab === "favorites") p.set("favorites", "1");
            if (this.pickerQuery) p.set("q", this.pickerQuery);
            if (this.pickerMuscle) p.set("muscle", this.pickerMuscle);
            try {
                const r = await fetch(this.searchUrl + "?" + p.toString(), {
                    headers: {
                        Accept: "application/json",
                    },
                });
                if (r.ok) this.pickerResults = await r.json();
            } catch (e) {}
        },
        selectExercise(ex) {
            const item = {
                uid: crypto.randomUUID(),
                exercise_type: ex.exercise_type,
                exercise_id: ex.exercise_id,
                name: ex.name,
                short_name: ex.short_name || ex.name,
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
                        duration: "01:00",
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
            this.pushSync();
        },
        async createCustomExercise() {
            if (!this.customForm.name.trim()) return;
            try {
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
                }
            } catch (e) {
                alert("Нет интернета для создания нового упражнения.");
            }
        },
        startRest(sec) {
            this.startRestUntil(Date.now() + sec * 1000);
        },
        startRestUntil(endsAt) {
            clearInterval(this.restTimer.interval);
            const initialLeft = Math.max(
                1,
                Math.ceil((endsAt - Date.now()) / 1000),
            );
            this.restTimer = {
                active: true,
                endsAt: endsAt,
                remaining: initialLeft,
                interval: setInterval(() => {
                    const left = Math.ceil(
                        (this.restTimer.endsAt - Date.now()) / 1000,
                    );
                    if (left > 0) {
                        this.restTimer.remaining = left;
                    } else {
                        this.stopRest();
                        this.beep();
                    }
                }, 500),
            };
            this.saveLocal(false);
        },
        adjustRest(d) {
            if (!this.restTimer.active) return;
            const nextEndsAt = Math.max(
                Date.now() + 5000,
                this.restTimer.endsAt + d * 1000,
            );
            this.startRestUntil(nextEndsAt);
        },
        stopRest() {
            clearInterval(this.restTimer.interval);
            this.restTimer = {
                active: false,
                endsAt: 0,
                remaining: 0,
                interval: null,
            };
            this.saveLocal(false);
        },
        async pushSync() {
            this.saveLocal(true);
            this.syncing = true;
            try {
                const res = await fetch(this.syncUrl, {
                    method: "POST",
                    headers: {
                        "Content-Type": "application/json",
                        Accept: "application/json",
                        "X-CSRF-TOKEN": document.querySelector(
                            'meta[name="csrf-token"]',
                        ).content,
                    },
                    body: JSON.stringify({
                        items: this.items,
                    }),
                });
                if (res.ok) {
                    const d = await res.json();
                    if (d.updated_at_ts) this.lastUpdatedTs = d.updated_at_ts;
                    this.offlinePending = false;
                    this.saveLocal(false);
                }
            } catch (e) {
            } finally {
                this.syncing = false;
            }
        },
        async pullSync() {
            if (this.syncing || this.finishing || this.offlinePending) return;
            try {
                const res = await fetch(this.syncUrl, {
                    headers: {
                        Accept: "application/json",
                    },
                });
                if (!res.ok) return;
                const data = await res.json();
                if (data.status === "completed" && data.redirect_url) {
                    localStorage.removeItem(this.storageKey);
                    window.location.href = data.redirect_url;
                    return;
                }
                if (data.started_at_ts) this.startedAtTs = data.started_at_ts;
                if (
                    data.updated_at_ts &&
                    data.updated_at_ts > this.lastUpdatedTs &&
                    Array.isArray(data.items)
                ) {
                    const expandedMap = Object.fromEntries(
                        this.items.map((i) => [i.uid, i.expanded]),
                    );
                    this.items = data.items.map((item) => ({
                        ...item,
                        expanded: expandedMap[item.uid] ?? item.expanded,
                    }));
                    this.lastUpdatedTs = data.updated_at_ts;
                    this.saveLocal(false);
                }
            } catch (e) {}
        },
        async finishWorkout() {
            this.finishing = true;
            try {
                const res = await fetch(this.finishUrl, {
                    method: "POST",
                    headers: {
                        "Content-Type": "application/json",
                        Accept: "application/json",
                        "X-CSRF-TOKEN": document.querySelector(
                            'meta[name="csrf-token"]',
                        ).content,
                    },
                    body: JSON.stringify({
                        items: this.items,
                        update_routine: this.updateRoutine,
                    }),
                });
                if (res.ok) {
                    const d = await res.json();
                    localStorage.removeItem(this.storageKey);
                    window.location.href = d.redirect_url;
                }
            } catch (e) {
                alert(
                    "Нет подключения к интернету. Все ваши подходы сохранены на телефоне — нажмите «Завершить» снова, когда появится сеть.",
                );
            } finally {
                this.finishing = false;
            }
        },
    };
}
