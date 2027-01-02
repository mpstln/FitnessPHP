import Alpine from "alpinejs";
import { floatingWorkoutPill } from "./components/floatingWorkoutPill";
import { exerciseCatalog } from "./components/exerciseCatalog";
import { routineEditor } from "./components/routineEditor";
import { activeWorkoutApp } from "./components/activeWorkoutApp";
import { workoutReport } from "./components/workoutReport";
import { calendarPage } from "./components/calendarPage";
import { avatarPicker } from "./components/avatarPicker";
import { exercisePreviewModal } from "./components/exercisePreviewModal";
import { toastManager } from "./components/toastManager";

window.Alpine = Alpine;

Alpine.data("floatingWorkoutPill", floatingWorkoutPill);
Alpine.data("exerciseCatalog", exerciseCatalog);
Alpine.data("routineEditor", routineEditor);
Alpine.data("activeWorkoutApp", activeWorkoutApp);
Alpine.data("workoutReport", workoutReport);
Alpine.data("calendarPage", calendarPage);
Alpine.data("avatarPicker", avatarPicker);
Alpine.data("exercisePreviewModal", exercisePreviewModal);
Alpine.data("toastManager", toastManager);

Alpine.start();
