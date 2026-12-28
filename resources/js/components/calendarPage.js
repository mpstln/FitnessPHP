export function calendarPage(days, todayDate) {
    return {
        days: days,
        todayDate: todayDate,
        selectedDate: null,

        openDay(dateStr) {
            this.selectedDate = dateStr;
        },

        selectedEvents() {
            if (!this.selectedDate) return new Array();
            const found = this.days.find(d => d.date === this.selectedDate);
            return found ? found.events : new Array();
        },

        formatDateRu(dateStr) {
            if (!dateStr) return '';
            const parts = dateStr.split('-');
            return parts.at(2) + '.' + parts.at(1) + '.' + parts.at(0);
        }
    };
}