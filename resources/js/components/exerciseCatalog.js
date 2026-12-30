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

        // Детальная модалка + режим редактирования всех параметров
        modalOpen: false,
        loadingModal: false,
        editMode: false,
        modalMenuOpen: false,
        savingEdit: false,
        active: null,
        editForm: {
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

        // Модалка создания своего упражнения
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

        // Модалка добавления в шаблон
        routineModalOpen: false,
        addingToRoutine: false,
        targetExercise: null,

        gender:
            localStorage.getItem("body_gender") ||
            document.body.dataset.gender ||
            "male",
        bodyPaths: null,

        showToast(msg) {
            this.toastMessage = msg;
            setTimeout(() => {
                this.toastMessage = "";
            }, 2800);
        },

        setGender(g) {
            this.gender = g;
            localStorage.setItem("body_gender", g);
        },

        async ensureBodyPaths() {
            if (this.bodyPaths) return;
            const res = await fetch("/data/body-paths.json");
            this.bodyPaths = await res.json();
        },

        renderBodySvg(side) {
            const d = this.bodyPaths?.[`${this.gender}_${side}`];
            if (!d || !d.parts?.length) return "";
            const pathsHtml = d.parts
                .map((part) => {
                    const fill = this.partColor(part);
                    return part.paths
                        .map(
                            (p) =>
                                `<path d="${p}" fill="${fill}" stroke="#181c23" stroke-width="2" />`,
                        )
                        .join("");
                })
                .join("");
            return `<svg viewBox="${d.viewBox || "0 0 724 1448"}" style="width: 100%; height: 220px;">${pathsHtml}</svg>`;
        },

        partColor(part) {
            if (part.type === "hair") return "#1f2937";
            if (part.type === "body") return "#374151";
            if (!this.active) return "#4b5563";

            const pm = this.editMode
                ? this.editForm.primary_muscle
                : this.active.primary_muscle;
            const sec = this.editMode
                ? this.editForm.secondary_muscles
                : this.active.secondary_muscles || [];

            if (pm === "full_body" && part.muscles.length > 0) return "#0984e3";
            if (part.muscles.includes(pm)) return "#0984e3";
            if (part.muscles.some((m) => sec.includes(m))) return "#74b9ff";
            return "#4b5563";
        },

        visiblePages() {
            const current = this.meta.current_page;
            const last = this.meta.last_page;
            if (last <= 7) return Array.from({ length: last }, (_, i) => i + 1);
            const pages = new Array(1);
            if (current > 3) pages.push("...");
            for (
                let i = Math.max(2, current - 1);
                i <= Math.min(last - 1, current + 1);
                i++
            )
                pages.push(i);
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
            )
                this.fetchList(p);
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

        async openModal(ex, startInEdit = false) {
            this.modalOpen = true;
            this.loadingModal = true;
            this.editMode = startInEdit;
            this.modalMenuOpen = false;

            try {
                await this.ensureBodyPaths();
                const res = await fetch(
                    `/exercises/item/${ex.exercise_type}/${ex.exercise_id}`,
                    {
                        headers: { Accept: "application/json" },
                    },
                );
                this.active = await res.json();
                this.fillEditForm(this.active);
            } finally {
                this.loadingModal = false;
            }
        },

        fillEditForm(data) {
            this.editForm = {
                name_ru: data.name_ru || "",
                name_en: data.name_en || "",
                short_name_ru: data.short_name_ru || "",
                primary_muscle: data.primary_muscle || "chest",
                secondary_muscles: [...(data.secondary_muscles || [])],
                equipment: data.equipment || "barbell",
                gif_url: data.gif_url || "",
                video_url: data.video_url || "",
                images_text: (data.images || []).join("\n"),
                instructions_text: (data.instructions_ru || []).join("\n"),
            };
        },

        closeModal() {
            this.modalOpen = false;
            this.editMode = false;
            this.modalMenuOpen = false;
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

        async saveEdit() {
            if (!this.active || this.savingEdit) return;
            this.savingEdit = true;
            try {
                const res = await fetch(
                    `/exercises/item/${this.active.exercise_type}/${this.active.exercise_id}`,
                    {
                        method: "PATCH",
                        headers: {
                            "Content-Type": "application/json",
                            Accept: "application/json",
                            "X-CSRF-TOKEN": document.querySelector(
                                'meta[name="csrf-token"]',
                            ).content,
                        },
                        body: JSON.stringify({
                            name_ru: this.editForm.name_ru,
                            name_en: this.editForm.name_en || null,
                            short_name_ru: this.editForm.short_name_ru,
                            primary_muscle: this.editForm.primary_muscle,
                            secondary_muscles: this.editForm.secondary_muscles,
                            equipment: this.editForm.equipment,
                            gif_url: this.editForm.gif_url || null,
                            video_url: this.editForm.video_url || null,
                            images: this.linesToArray(
                                this.editForm.images_text,
                            ),
                            instructions_ru: this.linesToArray(
                                this.editForm.instructions_text,
                            ),
                        }),
                    },
                );
                if (res.ok) {
                    this.active = await res.json();
                    this.fillEditForm(this.active);
                    this.editMode = false;

                    const card = this.items.find(
                        (i) => i.key === this.active.key,
                    );
                    if (card) {
                        card.name_ru = this.active.name_ru;
                        card.name_en =
                            this.active.name_en ||
                            (card.exercise_type === "custom"
                                ? "Личное упражнение"
                                : "");
                        card.primary_muscle = this.active.primary_muscle;
                        card.primary_muscle_label =
                            this.active.primary_muscle_label;
                        card.equipment = this.active.equipment;
                        card.equipment_label = this.active.equipment_label;
                        card.preview_url =
                            this.active.gif_url ||
                            this.active.images[0] ||
                            null;
                    }
                    this.showToast("Изменения сохранены");
                }
                if (!res.ok) {
                    const err = await res.json().catch(() => ({}));
                    alert(
                        err.message ||
                            "Проверьте правильность заполнения полей (ссылки должны начинаться с http:// или https://).",
                    );
                    return;
                }
            } finally {
                this.savingEdit = false;
            }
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
                if (this.active && this.active.key === ex.key)
                    this.active.is_favorite = data.is_favorite;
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
                }
                if (!res.ok) {
                    const err = await res.json().catch(() => ({}));
                    alert(
                        err.message ||
                            "Проверьте правильность заполнения полей (ссылки должны начинаться с http:// или https://).",
                    );
                    return;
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
                if (this.active && this.active.key === ex.key)
                    this.closeModal();
                this.showToast("Упражнение удалено");
            }
        },
    };
}
