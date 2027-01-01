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
    const outboxKey = "wk_outbox_" + workoutId;
    const commandUrl = syncUrl.replace(/\/sync$/, "/command");

    const saved = JSON.parse(localStorage.getItem(storageKey) || "null");
    const savedOutbox = JSON.parse(localStorage.getItem(outboxKey) || "[]");
    const startItems =
        saved && Array.isArray(saved.items) && savedOutbox.length > 0
            ? saved.items
            : initialItems;

    return {
        workoutId,
        storageKey,
        outboxKey,
        commandUrl,
        items: startItems,
        startedAtTs: startedAtTs,
        localVersion: (saved && saved.version) || 1,
        serverOffsetSec: (saved && saved.serverOffsetSec) || 0,
        outbox: Array.isArray(savedOutbox) ? savedOutbox : [],
        opSeq: 0,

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
        offlinePending: Array.isArray(savedOutbox) && savedOutbox.length > 0,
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

        serverNowSec() {
            return Math.floor(Date.now() / 1000) + this.serverOffsetSec;
        },

        updateServerOffset(serverTs) {
            if (typeof serverTs === "number" && serverTs > 0) {
                this.serverOffsetSec = serverTs - Math.floor(Date.now() / 1000);
            }
        },

        init() {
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
                        this.runExerciseTimer(t.uid, t.setIdx, t.endsAt, false);
                    } else {
                        const item = this.items.find((i) => i.uid === t.uid);
                        if (item) {
                            this.completeTimedSet(item, t.setIdx, t.endsAt);
                        }
                    }
                }
            }

            if (saved && saved.restEndsAt && saved.restEndsAt > Date.now()) {
                this.startRestUntil(saved.restEndsAt, false);
            }

            setInterval(() => {
                this.elapsedSeconds = Math.max(
                    0,
                    this.serverNowSec() - this.startedAtTs,
                );
            }, 1000);

            window.addEventListener("online", () => {
                if (this.outbox.length > 0) this.flushOutbox();
            });

            document.addEventListener("visibilitychange", () => {
                if (document.visibilityState === "visible") {
                    if (this.outbox.length > 0) {
                        this.flushOutbox();
                    } else {
                        this.pullSync();
                    }
                }
            });

            if (this.outbox.length > 0) {
                this.flushOutbox();
            } else {
                this.pullSync();
            }

            setInterval(() => {
                if (document.visibilityState === "hidden") return;
                if (this.outbox.length > 0) {
                    this.flushOutbox();
                } else {
                    this.pullSync();
                }
            }, 4000);
        },

        saveLocal() {
            this.offlinePending = this.outbox.length > 0;
            localStorage.setItem(this.outboxKey, JSON.stringify(this.outbox));
            localStorage.setItem(
                this.storageKey,
                JSON.stringify({
                    items: this.items,
                    version: this.localVersion,
                    serverOffsetSec: this.serverOffsetSec,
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

        enqueueCommand(type, payload = {}) {
            this.opSeq += 1;
            const opId =
                "web_" + this.workoutId + "_" + Date.now() + "_" + this.opSeq;
            this.outbox.push({
                op_id: opId,
                type: type,
                payload: payload,
            });
            this.saveLocal();
            this.flushOutbox();
        },

        async flushOutbox() {
            if (this.syncing || this.finishing || this.outbox.length === 0) {
                return;
            }

            const cmd = this.outbox[0];
            this.syncing = true;

            try {
                const res = await fetch(this.commandUrl, {
                    method: "POST",
                    headers: {
                        "Content-Type": "application/json",
                        Accept: "application/json",
                        "X-CSRF-TOKEN": document.querySelector(
                            'meta[name="csrf-token"]',
                        ).content,
                    },
                    body: JSON.stringify(cmd),
                });

                if (res.status === 404) {
                    this.clearLocalAndRedirect("/dashboard");
                    return;
                }

                if (res.ok) {
                    const data = await res.json();
                    this.updateServerOffset(data.server_ts);

                    if (data.status === "completed" && data.redirect_url) {
                        this.clearLocalAndRedirect(data.redirect_url);
                        return;
                    }

                    this.outbox.shift();
                    if (
                        typeof data.version === "number" &&
                        data.version > this.localVersion
                    ) {
                        this.localVersion = data.version;
                    }
                    this.saveLocal();
                    this.syncing = false;

                    if (this.outbox.length > 0) {
                        this.flushOutbox();
                    }
                    return;
                }
            } catch (e) {}

            this.syncing = false;
        },

        clearLocalAndRedirect(url) {
            localStorage.removeItem(this.storageKey);
            localStorage.removeItem(this.outboxKey);
            window.location.href = url;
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
                this.enqueueCommand("TIMER_ACTION", {
                    action: "ex_pause",
                    ex_uid: item.uid,
                    duration_sec: left,
                });
                return;
            }
            if (
                this.exTimer.uid === item.uid &&
                this.exTimer.status === "paused"
            ) {
                const rem = Math.max(1, this.exTimer.remaining);
                const endsAt = Date.now() + rem * 1000;
                this.runExerciseTimer(
                    item.uid,
                    this.exTimer.setIdx,
                    endsAt,
                    false,
                );
                this.enqueueCommand("TIMER_ACTION", {
                    action: "ex_start",
                    ex_uid: item.uid,
                    duration_sec: rem,
                });
                return;
            }
            clearInterval(this.exTimer.interval);
            const nextSetIdx = item.sets.findIndex((s) => !s.completed);
            const targetIdx = nextSetIdx !== -1 ? nextSetIdx : 0;
            const targetSet = item.sets[targetIdx];
            const totalSec = this.parseDurationToSeconds(targetSet?.duration);
            item.expanded = true;
            this.stopRest(false);
            this.runExerciseTimer(
                item.uid,
                targetIdx,
                Date.now() + totalSec * 1000,
                false,
            );
            this.enqueueCommand("TIMER_ACTION", {
                action: "ex_start",
                ex_uid: item.uid,
                duration_sec: totalSec,
            });
        },
        runExerciseTimer(uid, setIdx, endsAt, shouldSave = true) {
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
            if (shouldSave) {
                this.saveLocal();
            }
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
            if (item.rest_seconds > 0) {
                const restEndsAt = finishedAtMs + item.rest_seconds * 1000;
                if (restEndsAt > Date.now()) {
                    this.startRestUntil(restEndsAt, false);
                }
            }
            this.enqueueCommand("SET_TOGGLE", {
                ex_uid: item.uid,
                set_idx: setIdx,
                completed: true,
                rest_seconds: item.rest_seconds || 0,
            });
        },
        resetExerciseTimer(shouldSync = true) {
            clearInterval(this.exTimer.interval);
            this.exTimer = {
                uid: null,
                setIdx: -1,
                status: "idle",
                endsAt: 0,
                remaining: 0,
                interval: null,
            };
            if (shouldSync) {
                this.enqueueCommand("TIMER_ACTION", {
                    action: "ex_reset",
                });
            } else {
                this.saveLocal();
            }
        },
        toggleSet(item, sIdx) {
            const nextState = !item.sets[sIdx].completed;
            item.sets[sIdx].completed = nextState;
            if (this.exTimer.uid === item.uid) {
                this.resetExerciseTimer(false);
            }
            if (nextState && item.rest_seconds > 0) {
                this.startRestUntil(
                    Date.now() + item.rest_seconds * 1000,
                    false,
                );
            } else if (!nextState && this.restTimer.active) {
                this.stopRest(false);
            }
            this.enqueueCommand("SET_TOGGLE", {
                ex_uid: item.uid,
                set_idx: sIdx,
                completed: nextState,
                rest_seconds: item.rest_seconds || 0,
            });
        },
        onSetValueChange(item, sIdx, field, value) {
            if (field === "duration" && this.exTimer.uid === item.uid) {
                const newSec = this.parseDurationToSeconds(String(value));
                if (this.exTimer.status === "running") {
                    this.runExerciseTimer(
                        item.uid,
                        sIdx,
                        Date.now() + newSec * 1000,
                        false,
                    );
                } else if (this.exTimer.status === "paused") {
                    this.exTimer.remaining = newSec;
                }
            }
            this.enqueueCommand("SET_UPDATE", {
                ex_uid: item.uid,
                set_idx: sIdx,
                field: field,
                value: value,
                mode: "one",
            });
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
            this.enqueueCommand("SET_ADD", {
                ex_uid: item.uid,
            });
        },
        removeSet(item, i) {
            if (item.sets.length > 1) {
                item.sets.splice(i, 1);
                this.enqueueCommand("SET_REMOVE", {
                    ex_uid: item.uid,
                    set_idx: i,
                });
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
            this.enqueueCommand("SET_UPDATE", {
                ex_uid: item.uid,
                set_idx: sIdx,
                field: field,
                value: src[field],
                mode: direction,
            });
        },
        syncFullItems() {
            this.enqueueCommand("ITEMS_REPLACE", {
                items: this.items,
            });
        },
        duplicateItem(i) {
            const c = JSON.parse(JSON.stringify(this.items[i]));
            c.uid = crypto.randomUUID();
            this.items.splice(i + 1, 0, c);
            this.syncFullItems();
        },
        removeItem(i) {
            if (this.exTimer.uid === this.items[i]?.uid) {
                this.resetExerciseTimer(false);
            }
            this.items.splice(i, 1);
            this.syncFullItems();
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
            this.syncFullItems();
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
            this.syncFullItems();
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
            this.startRestUntil(Date.now() + sec * 1000, false);
            this.enqueueCommand("TIMER_ACTION", {
                action: "rest_start",
                duration_sec: sec,
            });
        },
        startRestUntil(endsAt, shouldSave = true) {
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
                        this.stopRest(false);
                        this.beep();
                    }
                }, 500),
            };
            if (shouldSave) {
                this.saveLocal();
            }
        },
        adjustRest(d) {
            if (!this.restTimer.active) return;
            const nextEndsAt = Math.max(
                Date.now() + 5000,
                this.restTimer.endsAt + d * 1000,
            );
            this.startRestUntil(nextEndsAt, false);
            this.enqueueCommand("TIMER_ACTION", {
                action: "rest_adjust",
                delta_sec: d,
            });
        },
        stopRest(shouldSync = true) {
            clearInterval(this.restTimer.interval);
            this.restTimer = {
                active: false,
                endsAt: 0,
                remaining: 0,
                interval: null,
            };
            if (shouldSync) {
                this.enqueueCommand("TIMER_ACTION", {
                    action: "rest_skip",
                });
            } else {
                this.saveLocal();
            }
        },
        applyServerTimerState(t) {
            if (!t) return;
            const nowMs = Date.now();

            if (t.ex_status === "running" && t.ex_rem > 0) {
                const item = this.items.find((i) => i.uid === t.ex_uid);
                const sIdx = item
                    ? Math.max(
                          0,
                          item.sets.findIndex((s) => !s.completed),
                      )
                    : 0;
                this.runExerciseTimer(
                    t.ex_uid,
                    sIdx,
                    nowMs + t.ex_rem * 1000,
                    false,
                );
            } else if (t.ex_status === "paused" && t.ex_rem > 0) {
                clearInterval(this.exTimer.interval);
                this.exTimer = {
                    uid: t.ex_uid,
                    setIdx: 0,
                    status: "paused",
                    endsAt: 0,
                    remaining: t.ex_rem,
                    interval: null,
                };
            } else if (t.ex_status === "idle" && this.exTimer.uid) {
                this.resetExerciseTimer(false);
            }

            if (t.rest_rem > 0) {
                this.startRestUntil(nowMs + t.rest_rem * 1000, false);
            } else if (this.restTimer.active) {
                this.stopRest(false);
            }
        },
        async pullSync() {
            if (this.syncing || this.finishing || this.outbox.length > 0) {
                return;
            }
            try {
                const res = await fetch(this.syncUrl, {
                    headers: { Accept: "application/json" },
                });
                if (res.status === 404) {
                    this.clearLocalAndRedirect("/dashboard");
                    return;
                }
                if (!res.ok) return;

                const data = await res.json();
                this.updateServerOffset(data.server_ts);

                if (data.status === "completed" && data.redirect_url) {
                    this.clearLocalAndRedirect(data.redirect_url);
                    return;
                }

                if (typeof data.elapsed_sec === "number") {
                    this.startedAtTs =
                        Math.floor(Date.now() / 1000) - data.elapsed_sec;
                } else if (data.started_at_ts) {
                    this.startedAtTs = data.started_at_ts;
                }

                if (
                    typeof data.version === "number" &&
                    data.version > this.localVersion
                ) {
                    this.localVersion = data.version;
                    if (Array.isArray(data.items)) {
                        const expandedMap = Object.fromEntries(
                            this.items.map((i) => [i.uid, i.expanded]),
                        );
                        this.items = data.items.map((item) => ({
                            ...item,
                            expanded: expandedMap[item.uid] ?? item.expanded,
                        }));
                    }
                    if (data.timer_state) {
                        this.applyServerTimerState(data.timer_state);
                    }
                    this.saveLocal();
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
                    this.clearLocalAndRedirect(d.redirect_url);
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
