window.APP_ELEMENTS = {
    // Kalender
    calendar: document.getElementById('calendar'),

    // Verlofboekingen
    dialog: document.getElementById('leaveDialog'),
    form: document.getElementById('leaveForm'),
    mode: document.getElementById('calculationMode'),
    hoursWrap: document.getElementById('hoursWrap'),
    calculationWrap: document.getElementById('calculationWrap'),
    errorEl: document.getElementById('formError'),
    deleteButton: document.getElementById('deleteLeave'),
    entryType: document.getElementById('entryType'),
    leaveFields: document.getElementById('leaveFields'),
    creditFields: document.getElementById('creditFields'),
    startDateInput: document.getElementById('startDate'),
    endDateInput: document.getElementById('endDate'),
    startTimeInput: document.getElementById('startTime'),
    endTimeInput: document.getElementById('endTime'),
    creditDateInput: document.getElementById('creditDate'),
    creditMinutesInput: document.getElementById('creditMinutes'),

    dialogTitle: document.getElementById('dialogTitle'),
    leaveId: document.getElementById('leaveId'),
    employeeId: document.getElementById('employeeId'),
    hours: document.getElementById('hours'),
    note: document.getElementById('note'),
    addLeave: document.getElementById('addLeave'),
    closeDialog: document.getElementById('closeDialog'),
    cancelDialog: document.getElementById('cancelDialog'),

    // Saldo
    availableHours: document.getElementById('availableHours'),
    usedHours: document.getElementById('usedHours'),
    remainingHours: document.getElementById('remainingHours'),
    availableDays: document.getElementById('availableDays'),
    usedDays: document.getElementById('usedDays'),
    remainingDays: document.getElementById('remainingDays'),
    remainingHoursWrapper: document.getElementById('remainingHoursWrapper'),

    // Uitbetalingen
    payoutDialog: document.getElementById('payoutDialog'),
    payoutForm: document.getElementById('payoutForm'),
    payoutHistory: document.getElementById('payoutHistory'),
    payoutError: document.getElementById('payoutError'),
    payoutDateInput: document.getElementById('payoutDate'),
    payoutHoursInput: document.getElementById('payoutHours'),
    payoutNoteInput: document.getElementById('payoutNote'),
    payoutEmployeeInput: document.getElementById('payoutEmployeeId'),
    addPayout: document.getElementById('addPayout'),
    closePayoutDialog: document.getElementById('closePayoutDialog'),
    cancelPayoutDialog: document.getElementById('cancelPayoutDialog'),

    // Meldingen
    notificationButton: document.getElementById('notificationButton'),
    notificationBadge: document.getElementById('notificationBadge'),
    notificationDialog: document.getElementById('notificationDialog'),
    notificationList: document.getElementById('notificationList'),
    closeNotificationDialog: document.getElementById('closeNotificationDialog')
};