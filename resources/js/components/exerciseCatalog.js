export function exerciseCatalog(
    initialData,
    initialFilters,
    baseUrl,
    routines,
) {
    return {
        baseUrl: baseUrl,
        items: initialData.items,
        meta: initialData.meta,
        filters: initialFilters,
        routines: routines || [],
        loadingList: false,
        targetPage: initialData.meta.current_page,
        toastMessage: "",

        createModalOpen: false,
        creatingCustom: false,
        customForm: {
            name_ru: "",
            name_en: "",
            short_name_ru: "",
            primary_muscle: "chest",
            secondary_muscles: [],
            equipment: "barbell",
            gif_url: "",
            video_url: "",
            images_text: "",
            instructions_text: "",
        },

        routineModalOpen: false,
        addingToRoutine: false,
        targetExercise: null,

        showToast(msg) {
            window.dispatchEvent(new CustomEvent("toast", { detail: msg }));
        },

        visiblePages() {
            const current = this.meta.current_page;
            const last = this.meta.last_page;
            if (last <= 7) return Array.from({ length: last }, (_, i) => i + 1);
            const pages = [1];
            if (current > 3) pages.push("...");
            for (
                let i = Math.max(2, current - 1);
                i <= Math.min(last - 1, current + 1);
                i++
            ) {
                pages.push(i);
            }
            if (current < last - 2) pages.push("...");
            pages.push(last);
            return pages;
        },

        jumpToPage() {
            const p = Number(this.targetPage);
            if (
                p >= 1 &&
                p <= this.meta.last_page &&
                p !== this.meta.current_page
            ) {
                this.fetchList(p);
            }
        },

        async fetchList(page = 1) {
            this.loadingList = true;
            const params = new URLSearchParams();
            if (this.filters.q) params.set("q", this.filters.q);
            if (this.filters.muscle) params.set("muscle", this.filters.muscle);
            if (this.filters.equipment)
                params.set("equipment", this.filters.equipment);
            if (this.filters.muscle && this.filters.secondary)
                params.set("secondary", "1");
            if (this.filters.favorites) params.set("favorites", "1");
            if (page > 1) params.set("page", page);

            const url =
                this.baseUrl +
                (params.toString() ? "?" + params.toString() : "");
            try {
                const res = await fetch(url, {
                    headers: { Accept: "application/json" },
                });
                const data = await res.json();
                this.items = data.items;
                this.meta = data.meta;
                this.targetPage = data.meta.current_page;
                window.history.replaceState({}, "", url);
                window.scrollTo({ top: 0, behavior: "smooth" });
            } finally {
                this.loadingList = false;
            }
        },

        resetFilters() {
            this.filters = {
                q: "",
                muscle: "",
                equipment: "",
                secondary: false,
                favorites: false,
            };
            this.fetchList(1);
        },

        toggleSecondary(arr, key) {
            const idx = arr.indexOf(key);
            if (idx === -1) arr.push(key);
            else arr.splice(idx, 1);
        },

        linesToArray(text) {
            return String(text || "")
                .split("\n")
                .map((s) => s.trim())
                .filter(Boolean);
        },

        async toggleFavorite(ex, event = null) {
            if (event) event.stopPropagation();
            const res = await fetch("/exercises/favorite", {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    Accept: "application/json",
                    "X-CSRF-TOKEN": document.querySelector(
                        'meta[name="csrf-token"]',
                    ).content,
                },
                body: JSON.stringify({
                    exercise_type: ex.exercise_type,
                    exercise_id: ex.exercise_id,
                }),
            });
            if (res.ok) {
                const data = await res.json();
                ex.is_favorite = data.is_favorite;
                const card = this.items.find((i) => i.key === ex.key);
                if (card) card.is_favorite = data.is_favorite;

                if (this.filters.favorites && !data.is_favorite) {
                    this.items = this.items.filter((i) => i.key !== ex.key);
                } else {
                    this.items = [...this.items].sort((a, b) => {
                        if (a.is_favorite !== b.is_favorite)
                            return b.is_favorite ? 1 : -1;
                        return a.name_ru.localeCompare(b.name_ru, "ru");
                    });
                }
                this.showToast(
                    data.is_favorite
                        ? "Добавлено в избранное"
                        : "Убрано из избранного",
                );
            }
        },

        syncUpdatedCard(updated) {
            if (!updated || !updated.key) return;
            const card = this.items.find((i) => i.key === updated.key);
            if (card) {
                card.name_ru = updated.name_ru;
                card.name_en =
                    updated.name_en ||
                    (card.exercise_type === "custom"
                        ? "Личное упражнение"
                        : "");
                card.primary_muscle = updated.primary_muscle;
                card.primary_muscle_label = updated.primary_muscle_label;
                card.equipment = updated.equipment;
                card.equipment_label = updated.equipment_label;
                card.preview_url = updated.preview_url;
                card.is_favorite = updated.is_favorite;
            }
            if (this.filters.favorites && !updated.is_favorite) {
                this.items = this.items.filter((i) => i.key !== updated.key);
            } else {
                this.items = [...this.items].sort((a, b) => {
                    if (a.is_favorite !== b.is_favorite)
                        return b.is_favorite ? 1 : -1;
                    return a.name_ru.localeCompare(b.name_ru, "ru");
                });
            }
        },

        openAddToRoutine(ex, event = null) {
            if (event) event.stopPropagation();
            this.targetExercise = {
                type: ex.exercise_type,
                id: ex.exercise_id,
                name: ex.name_ru,
            };
            this.routineModalOpen = true;
        },

        async confirmAddToRoutine(routineId) {
            if (!this.targetExercise || this.addingToRoutine) return;
            this.addingToRoutine = true;
            try {
                const res = await fetch("/exercises/add-to-routine", {
                    method: "POST",
                    headers: {
                        "Content-Type": "application/json",
                        Accept: "application/json",
                        "X-CSRF-TOKEN": document.querySelector(
                            'meta[name="csrf-token"]',
                        ).content,
                    },
                    body: JSON.stringify({
                        routine_id: routineId,
                        exercise_type: this.targetExercise.type,
                        exercise_id: this.targetExercise.id,
                    }),
                });
                if (res.ok) {
                    const data = await res.json();
                    this.routineModalOpen = false;
                    this.showToast(data.message);
                }
            } finally {
                this.addingToRoutine = false;
            }
        },

        async submitCustomExercise() {
            if (!this.customForm.name_ru.trim() || this.creatingCustom) return;
            this.creatingCustom = true;
            try {
                const res = await fetch("/exercises/custom", {
                    method: "POST",
                    headers: {
                        "Content-Type": "application/json",
                        Accept: "application/json",
                        "X-CSRF-TOKEN": document.querySelector(
                            'meta[name="csrf-token"]',
                        ).content,
                    },
                    body: JSON.stringify({
                        name_ru: this.customForm.name_ru.trim(),
                        name_en: this.customForm.name_en.trim() || null,
                        short_name_ru:
                            this.customForm.short_name_ru.trim() || null,
                        primary_muscle: this.customForm.primary_muscle,
                        secondary_muscles: this.customForm.secondary_muscles,
                        equipment: this.customForm.equipment,
                        gif_url: this.customForm.gif_url.trim() || null,
                        video_url: this.customForm.video_url.trim() || null,
                        images: this.linesToArray(this.customForm.images_text),
                        instructions_ru: this.linesToArray(
                            this.customForm.instructions_text,
                        ),
                    }),
                });
                if (res.ok) {
                    const created = await res.json();
                    if (!this.filters.favorites) {
                        const favs = this.items.filter((i) => i.is_favorite);
                        const nonFavs = this.items.filter(
                            (i) => !i.is_favorite,
                        );
                        this.items = [...favs, created, ...nonFavs];
                        this.meta.total++;
                    }
                    this.customForm = {
                        name_ru: "",
                        name_en: "",
                        short_name_ru: "",
                        primary_muscle: "chest",
                        secondary_muscles: [],
                        equipment: "barbell",
                        gif_url: "",
                        video_url: "",
                        images_text: "",
                        instructions_text: "",
                    };
                    this.createModalOpen = false;
                    this.showToast("Своё упражнение создано");
                } else {
                    const err = await res.json().catch(() => ({}));
                    window.dispatchEvent(
                        new CustomEvent("toast", {
                            detail: {
                                message:
                                    err.message ||
                                    "Проверьте правильность заполнения полей",
                                type: "error",
                            },
                        }),
                    );
                }
            } finally {
                this.creatingCustom = false;
            }
        },

        async deleteCustomExercise(ex) {
            if (ex.exercise_type !== "custom") return;
            if (!confirm(`Удалить личное упражнение «${ex.name_ru}»?`)) return;
            const res = await fetch(`/exercises/custom/${ex.exercise_id}`, {
                method: "DELETE",
                headers: {
                    Accept: "application/json",
                    "X-CSRF-TOKEN": document.querySelector(
                        'meta[name="csrf-token"]',
                    ).content,
                },
            });
            if (res.ok) {
                this.items = this.items.filter((i) => i.key !== ex.key);
                this.meta.total = Math.max(0, this.meta.total - 1);
                this.showToast("Упражнение удалено");
            }
        },
    };
}
