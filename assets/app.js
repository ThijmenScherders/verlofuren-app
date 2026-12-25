
document.addEventListener('DOMContentLoaded', () => {

    /*
    |--------------------------------------------------------------------------
    | Centrale app-instellingen
    |--------------------------------------------------------------------------
    */

    window.AppState = {

        c: window.APP_CONFIG,
        e: window.APP_ELEMENTS,

        calendar: null,
        currentBalanceYear: new Date().getFullYear(),
        editingRequestId: null,

        temp: {}

    };

    if (!window.AppState.c || !window.AppState.e) {
        console.error('APP_CONFIG of APP_ELEMENTS is niet geladen.');
        return;
    }

    if (!window.AppState.e.calendar) return;

    /*
    |--------------------------------------------------------------------------
    | Hulpfuncties
    |--------------------------------------------------------------------------
    */

    function E(name) {
        return window.AppState.e[name];
    }

    function C(name) {
        return window.AppState.c[name];
    }

    function localDate(date) {

        return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;

    }

    function formatHours(value) {

        return Number(value).toLocaleString(C('dateLocale'), {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });

    }

    async function request(url, options = {}) {

        window.AppState.temp.response = await fetch(url, options);

        window.AppState.temp.data = await window.AppState.temp.response.json().catch(() => ({}));

        if (!window.AppState.temp.response.ok) {
            throw new Error(window.AppState.temp.data.error || 'Er ging iets mis.');
        }

        return window.AppState.temp.data;

    }

    /*
    |--------------------------------------------------------------------------
    | Eigen bevestigingsvenster
    |--------------------------------------------------------------------------
    */

    function showConfirmDialog(message) {

        return new Promise((resolve) => {

            window.AppState.temp.confirmDialog = document.createElement('dialog');

            window.AppState.temp.confirmDialog.className = 'confirm-dialog';

            window.AppState.temp.heading = document.createElement('div');
            window.AppState.temp.heading.className = 'modal-heading';

            window.AppState.temp.title = document.createElement('h2');
            window.AppState.temp.title.textContent = 'Weet je het zeker?';

            window.AppState.temp.heading.appendChild(window.AppState.temp.title);

            window.AppState.temp.message = document.createElement('p');
            window.AppState.temp.message.className = 'confirm-message';
            window.AppState.temp.message.textContent = message;

            window.AppState.temp.actions = document.createElement('div');
            window.AppState.temp.actions.className = 'modal-actions';

            window.AppState.temp.spacer = document.createElement('span');
            window.AppState.temp.spacer.className = 'spacer';

            window.AppState.temp.cancelButton = document.createElement('button');
            window.AppState.temp.cancelButton.type = 'button';
            window.AppState.temp.cancelButton.className = 'button secondary';
            window.AppState.temp.cancelButton.textContent = 'Annuleren';

            window.AppState.temp.confirmButton = document.createElement('button');
            window.AppState.temp.confirmButton.type = 'button';
            window.AppState.temp.confirmButton.className = 'button confirm-delete-button';
            window.AppState.temp.confirmButton.textContent = 'Aanvraag verwijderen';

            window.AppState.temp.actions.append(
                window.AppState.temp.spacer,
                window.AppState.temp.cancelButton,
                window.AppState.temp.confirmButton
            );

            window.AppState.temp.confirmDialog.append(
                window.AppState.temp.heading,
                window.AppState.temp.message,
                window.AppState.temp.actions
            );

            document.body.appendChild(window.AppState.temp.confirmDialog);

            window.AppState.temp.finished = false;

            window.AppState.temp.finish = (result) => {

                if (window.AppState.temp.finished) return;

                window.AppState.temp.finished = true;

                window.AppState.temp.confirmDialog.close();
                window.AppState.temp.confirmDialog.remove();

                resolve(result);

            };

            window.AppState.temp.cancelButton.addEventListener('click', () => {
                window.AppState.temp.finish(false);
            });

            window.AppState.temp.confirmButton.addEventListener('click', () => {
                window.AppState.temp.finish(true);
            });

            window.AppState.temp.confirmDialog.addEventListener('cancel', (event) => {
                event.preventDefault();
                window.AppState.temp.finish(false);
            });

            window.AppState.temp.confirmDialog.showModal();

        });

    }

    /*
    |--------------------------------------------------------------------------
    | Meldingen
    |--------------------------------------------------------------------------
    */

    function updateNotificationBadge(unreadCount) {

        if (!E('notificationBadge')) return;

        E('notificationBadge').classList.toggle(
            'hidden',
            Number(unreadCount) <= 0
        );

    }

    function formatNotificationDate(dateValue) {

        if (!dateValue) return '';

        window.AppState.temp.notificationDate = new Date(
            dateValue.replace(' ', 'T')
        );

        if (Number.isNaN(window.AppState.temp.notificationDate.getTime())) {
            return dateValue;
        }

        return window.AppState.temp.notificationDate.toLocaleString(C('dateLocale'), {
            day: '2-digit',
            month: '2-digit',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit'
        });

    }

    function renderNotifications(notifications) {

        if (!E('notificationList')) return;

        E('notificationList').replaceChildren();

        if (!notifications || notifications.length === 0) {

            window.AppState.temp.emptyMessage = document.createElement('p');

            window.AppState.temp.emptyMessage.className = 'muted';
            window.AppState.temp.emptyMessage.textContent = 'Je hebt momenteel geen meldingen.';

            E('notificationList').appendChild(window.AppState.temp.emptyMessage);

            return;

        }

        notifications.forEach((notification) => {

            window.AppState.temp.item = document.createElement('div');

            window.AppState.temp.item.className = 'notification-item';

            if (!notification.read_at) {
                window.AppState.temp.item.classList.add('unread');
            }

            window.AppState.temp.title = document.createElement('h3');
            window.AppState.temp.title.textContent = notification.title;

            window.AppState.temp.message = document.createElement('p');
            window.AppState.temp.message.textContent = notification.message;

            window.AppState.temp.date = document.createElement('small');
            window.AppState.temp.date.textContent = formatNotificationDate(notification.created_at);

            window.AppState.temp.item.append(
                window.AppState.temp.title,
                window.AppState.temp.message,
                window.AppState.temp.date
            );

            E('notificationList').appendChild(window.AppState.temp.item);

        });

    }

    async function loadNotifications() {

        if (!E('notificationButton') || !E('notificationBadge')) return;

        try {

            window.AppState.temp.notificationData = await request(
                `${C('apiUrl')}?notifications=1`
            );

            renderNotifications(window.AppState.temp.notificationData.notifications || []);

            updateNotificationBadge(window.AppState.temp.notificationData.unread_count || 0);

        } catch (err) {

            console.error('Meldingen ophalen mislukt:', err);

        }

    }

    async function markNotificationsRead() {

        try {

            await request(C('apiUrl'), {

                method: 'POST',

                headers: {
                    'Content-Type': 'application/json'
                },

                body: JSON.stringify({

                    action: 'mark_notifications_read',
                    csrf: C('csrf')

                })

            });

            updateNotificationBadge(0);

            await loadNotifications();

        } catch (err) {

            console.error('Meldingen markeren als gelezen mislukt:', err);

        }

    }

    async function openNotificationDialog() {

        if (!E('notificationDialog')) return;

        E('notificationDialog').showModal();

        if (E('notificationList')) {
            E('notificationList').textContent = 'Meldingen worden geladen...';
        }

        await loadNotifications();

        await markNotificationsRead();

    }

    if (E('notificationButton') && E('notificationDialog')) {

        E('notificationButton').addEventListener(
            'click',
            openNotificationDialog
        );

    }

    if (E('closeNotificationDialog') && E('notificationDialog')) {

        E('closeNotificationDialog').addEventListener(
            'click',
            () => E('notificationDialog').close()
        );

    }

    loadNotifications();

    /*
    |--------------------------------------------------------------------------
    | Saldo
    |--------------------------------------------------------------------------
    */

    async function updateBalance(year) {

        try {

            window.AppState.temp.balanceData = await request(
                `${C('apiUrl')}?balance_year=${encodeURIComponent(year)}`
            );

            if (
                !E('availableHours') ||
                !E('usedHours') ||
                !E('remainingHours') ||
                !E('availableDays') ||
                !E('usedDays') ||
                !E('remainingDays')
            ) {
                return;
            }

            window.AppState.temp.totalAvailable = Number(window.AppState.temp.balanceData.total_available);
            window.AppState.temp.used = Number(window.AppState.temp.balanceData.used);
            window.AppState.temp.remaining = Number(window.AppState.temp.balanceData.remaining);
            window.AppState.temp.hoursPerDay = Number(window.AppState.temp.balanceData.hours_per_day);

            if (
                !Number.isFinite(window.AppState.temp.totalAvailable) ||
                !Number.isFinite(window.AppState.temp.used) ||
                !Number.isFinite(window.AppState.temp.remaining) ||
                !Number.isFinite(window.AppState.temp.hoursPerDay) ||
                window.AppState.temp.hoursPerDay <= 0
            ) {
                throw new Error('Ongeldige saldogegevens ontvangen.');
            }

            E('availableHours').textContent = formatHours(window.AppState.temp.totalAvailable);
            E('usedHours').textContent = formatHours(window.AppState.temp.used);
            E('remainingHours').textContent = formatHours(window.AppState.temp.remaining);

            E('availableDays').textContent = formatHours(window.AppState.temp.totalAvailable / window.AppState.temp.hoursPerDay);
            E('usedDays').textContent = formatHours(window.AppState.temp.used / window.AppState.temp.hoursPerDay);
            E('remainingDays').textContent = formatHours(window.AppState.temp.remaining / window.AppState.temp.hoursPerDay);

            if (E('remainingHoursWrapper')) {

                E('remainingHoursWrapper').classList.toggle(
                    'negative',
                    window.AppState.temp.remaining < 0
                );

            }

        } catch (err) {

            console.error('Saldo ophalen mislukt:', err);

        }

    }

    /*
    |--------------------------------------------------------------------------
    | Uitbetalingen
    |--------------------------------------------------------------------------
    */

    async function loadPayoutHistory(year = window.AppState.currentBalanceYear) {

        if (!E('payoutHistory')) return;

        E('payoutHistory').textContent = 'Uitbetalingen worden geladen...';

        try {

            window.AppState.temp.payoutUrl =
                `${C('apiUrl')}?payouts_year=${encodeURIComponent(year)}`;

            if (E('payoutEmployeeInput') && E('payoutEmployeeInput').value) {

                window.AppState.temp.payoutUrl +=
                    `&user_id=${encodeURIComponent(E('payoutEmployeeInput').value)}`;

            }

            window.AppState.temp.payoutData = await request(window.AppState.temp.payoutUrl);

            window.AppState.temp.payouts = Array.isArray(window.AppState.temp.payoutData)
                ? window.AppState.temp.payoutData
                : (window.AppState.temp.payoutData.payouts || window.AppState.temp.payoutData.entries || []);

            E('payoutHistory').replaceChildren();

            if (window.AppState.temp.payouts.length === 0) {

                window.AppState.temp.emptyMessage = document.createElement('p');

                window.AppState.temp.emptyMessage.className = 'muted';
                window.AppState.temp.emptyMessage.textContent =
                    `Er zijn nog geen uitbetalingen geregistreerd voor ${year}.`;

                E('payoutHistory').appendChild(window.AppState.temp.emptyMessage);

                return;

            }

            window.AppState.temp.table = document.createElement('table');
            window.AppState.temp.table.className = 'payout-table';

            window.AppState.temp.thead = document.createElement('thead');
            window.AppState.temp.headerRow = document.createElement('tr');

            ['Datum', 'Medewerker', 'Aantal uren', 'Opmerking', 'Actie'].forEach((header) => {

                window.AppState.temp.th = document.createElement('th');
                window.AppState.temp.th.textContent = header;

                window.AppState.temp.headerRow.appendChild(window.AppState.temp.th);

            });

            window.AppState.temp.thead.appendChild(window.AppState.temp.headerRow);
            window.AppState.temp.table.appendChild(window.AppState.temp.thead);

            window.AppState.temp.tbody = document.createElement('tbody');

            window.AppState.temp.payouts.forEach((payout) => {

                window.AppState.temp.row = document.createElement('tr');

                window.AppState.temp.dateCell = document.createElement('td');
                window.AppState.temp.employeeCell = document.createElement('td');
                window.AppState.temp.hoursCell = document.createElement('td');
                window.AppState.temp.noteCell = document.createElement('td');
                window.AppState.temp.actionCell = document.createElement('td');

                window.AppState.temp.date = new Date(`${payout.payout_date}T00:00:00`);

                window.AppState.temp.dateCell.textContent = Number.isNaN(window.AppState.temp.date.getTime())
                    ? payout.payout_date
                    : window.AppState.temp.date.toLocaleDateString(C('dateLocale'));

                window.AppState.temp.employeeCell.textContent = payout.name || 'Medewerker';
                window.AppState.temp.hoursCell.textContent = `${formatHours(payout.hours)} uur`;
                window.AppState.temp.noteCell.textContent = payout.note || '—';

                window.AppState.temp.deletePayoutButton = document.createElement('button');
                window.AppState.temp.deletePayoutButton.type = 'button';
                window.AppState.temp.deletePayoutButton.className = 'button secondary payout-delete-button';
                window.AppState.temp.deletePayoutButton.textContent = 'Verwijderen';

                window.AppState.temp.deletePayoutButton.addEventListener('click', () => {
                    deletePayout(payout.id);
                });

                window.AppState.temp.actionCell.appendChild(window.AppState.temp.deletePayoutButton);

                window.AppState.temp.row.append(
                    window.AppState.temp.dateCell,
                    window.AppState.temp.employeeCell,
                    window.AppState.temp.hoursCell,
                    window.AppState.temp.noteCell,
                    window.AppState.temp.actionCell
                );

                window.AppState.temp.tbody.appendChild(window.AppState.temp.row);

            });

            window.AppState.temp.table.appendChild(window.AppState.temp.tbody);
            E('payoutHistory').appendChild(window.AppState.temp.table);

        } catch (err) {

            console.error('Uitbetalingen ophalen mislukt:', err);

            E('payoutHistory').textContent =
                `Uitbetalingen konden niet worden opgehaald: ${err.message}`;

        }

    }

    async function deletePayout(id) {

        if (!confirm('Weet je zeker dat je deze uitbetaling wilt verwijderen?')) {
            return;
        }

        try {

            await request(C('apiUrl'), {

                method: 'POST',

                headers: {
                    'Content-Type': 'application/json'
                },

                body: JSON.stringify({

                    action: 'delete_payout',
                    id: id,
                    csrf: C('csrf')

                })

            });

            await updateBalance(window.AppState.currentBalanceYear);

            await loadPayoutHistory(window.AppState.currentBalanceYear);

        } catch (err) {

            alert(err.message);

        }

    }

    function openPayoutDialog() {

        if (!E('payoutDialog') || !E('payoutForm')) return;

        E('payoutForm').reset();

        E('payoutDateInput').value = localDate(new Date());

        if (E('payoutEmployeeInput') && !C('isAdmin')) {
            E('payoutEmployeeInput').value = C('currentUserId');
        }

        E('payoutError').textContent = '';

        E('payoutDialog').showModal();

    }

    if (E('payoutForm')) {

        E('payoutForm').addEventListener('submit', async (event) => {

            event.preventDefault();

            E('payoutError').textContent = '';

            window.AppState.temp.payoutHours = Number(E('payoutHoursInput').value);

            if (!E('payoutDateInput').value) {

                E('payoutError').textContent =
                    'Vul een datum in voor de uitbetaling.';

                return;

            }

            if (
                !Number.isFinite(window.AppState.temp.payoutHours) ||
                window.AppState.temp.payoutHours <= 0 ||
                window.AppState.temp.payoutHours > C('maxPayoutHours')
            ) {

                E('payoutError').textContent =
                    'Vul een geldig aantal uren in.';

                return;

            }

            window.AppState.temp.payload = {

                action: 'save_payout',
                csrf: C('csrf'),
                payout_date: E('payoutDateInput').value,
                hours: window.AppState.temp.payoutHours,
                note: E('payoutNoteInput').value

            };

            if (E('payoutEmployeeInput')) {
                window.AppState.temp.payload.user_id = Number(E('payoutEmployeeInput').value);
            }

            try {

                window.AppState.temp.saveData = await request(C('apiUrl'), {

                    method: 'POST',

                    headers: {
                        'Content-Type': 'application/json'
                    },

                    body: JSON.stringify(window.AppState.temp.payload)

                });

                E('payoutDialog').close();

                window.AppState.temp.payoutYear =
                    Number(E('payoutDateInput').value.slice(0, 4));

                // Een medewerker heeft een aanvraag ingediend.
                // De uitbetaling is nog niet definitief en verandert het saldo niet.

                if (window.AppState.temp.saveData.pending) {

                    alert(
                        'Je verlofuitbetalingsaanvraag is succesvol ingediend!\n\n' +
                        'De aanvraag staat nu in afwachting van goedkeuring door de beheerder.\n\n' +
                        'Je verlofsaldo wordt pas aangepast nadat de aanvraag is goedgekeurd.'
                    );

                    await loadNotifications();

                    return;

                }

                // Een directe uitbetaling door de beheerder is definitief.

                await updateBalance(window.AppState.temp.payoutYear);

                await loadPayoutHistory(window.AppState.currentBalanceYear);

                if (window.AppState.temp.payoutYear !== window.AppState.currentBalanceYear) {
                    await loadPayoutHistory(window.AppState.temp.payoutYear);
                }

                alert('De verlofuitbetaling is succesvol geregistreerd.');

            } catch (err) {

                E('payoutError').textContent = err.message;

            }

        });

    }

    /*
    |--------------------------------------------------------------------------
    | Boekingen
    |--------------------------------------------------------------------------
    */

    function setEntryTypeUI() {

        window.AppState.temp.type = E('entryType').value;

        window.AppState.temp.isCredit = window.AppState.temp.type === 'time_credit';
        window.AppState.temp.isSick = window.AppState.temp.type === 'sick';

        window.AppState.temp.isAppointment = [
            'doctor',
            'dentist',
            'specialist'
        ].includes(window.AppState.temp.type);

        window.AppState.temp.isNonLeave =
            window.AppState.temp.isCredit ||
            window.AppState.temp.isSick ||
            window.AppState.temp.isAppointment;

        E('leaveFields').classList.toggle('hidden', window.AppState.temp.isCredit);
        E('creditFields').classList.toggle('hidden', !window.AppState.temp.isCredit);

        E('startDateInput').required = !window.AppState.temp.isCredit;
        E('endDateInput').required = !window.AppState.temp.isCredit;
        E('startTimeInput').required = !window.AppState.temp.isCredit;
        E('endTimeInput').required = !window.AppState.temp.isCredit;

        E('creditDateInput').required = window.AppState.temp.isCredit;
        E('creditMinutesInput').required = window.AppState.temp.isCredit;

        E('calculationWrap').classList.toggle('hidden', window.AppState.temp.isNonLeave);

        if (window.AppState.temp.isNonLeave) {
            E('mode').value = 'automatic';
        }

        E('mode').disabled = window.AppState.temp.isNonLeave;

        E('hoursWrap').classList.toggle(
            'hidden',
            window.AppState.temp.isNonLeave || E('mode').value !== 'manual'
        );

        window.AppState.temp.titles = {
            leave: 'Verlof aanvragen',
            sick: 'Ziekte registreren',
            time_credit: 'Tijd-voor-tijd toevoegen',
            doctor: 'Doktersafspraak aanvragen',
            dentist: 'Tandartsafspraak aanvragen',
            specialist: 'Specialistafspraak aanvragen'
        };

        E('dialogTitle').textContent =
            window.AppState.temp.titles[window.AppState.temp.type] || 'Boeking toevoegen';

    }

    function setModeUI() {

        window.AppState.temp.isNonLeave = [
            'sick',
            'doctor',
            'dentist',
            'specialist'
        ].includes(E('entryType').value);

        E('hoursWrap').classList.toggle(
            'hidden',
            window.AppState.temp.isNonLeave || E('mode').value !== 'manual'
        );

    }

    E('entryType').addEventListener('change', setEntryTypeUI);
    E('mode').addEventListener('change', setModeUI);

    // Nieuwe boeking openen.
    function openNew(start, end) {

        window.AppState.editingRequestId = null;

        E('form').reset();

        E('leaveId').value = '';

        E('entryType').value = 'leave';

        window.AppState.temp.today = localDate(new Date());

        E('startDateInput').value = start || window.AppState.temp.today;
        E('endDateInput').value = end || start || window.AppState.temp.today;

        E('creditDateInput').value = start || window.AppState.temp.today;

        E('startTimeInput').value = C('defaultStartTime');
        E('endTimeInput').value = C('defaultEndTime');

        E('creditMinutesInput').value = C('defaultCreditMinutes');

        if (E('employeeId') && !C('isAdmin')) {
            E('employeeId').value = C('currentUserId');
        }

        E('mode').value = 'automatic';

        setModeUI();
        setEntryTypeUI();

        E('errorEl').textContent = '';

        E('deleteButton').textContent = 'Boeking verwijderen';
        E('deleteButton').classList.add('hidden');

        E('dialog').showModal();

    }

    // Bestaande boeking of aanvraag aanpassen.
    function openEdit(event) {

        window.AppState.temp.eventProps = event.extendedProps || {};

        if (window.AppState.temp.eventProps.holiday) return;

        window.AppState.temp.isPendingRequest =
            window.AppState.temp.eventProps.pending_request ||
            window.AppState.temp.eventProps.request_status === 'pending';

        if (window.AppState.temp.isPendingRequest) {

            if (C('isAdmin')) {
                return;
            }

            window.AppState.editingRequestId = window.AppState.temp.eventProps.request_id;

        } else {

            window.AppState.editingRequestId = null;

        }

        E('form').reset();

        E('leaveId').value =
            window.AppState.temp.isPendingRequest ? '' : event.id;

        if (window.AppState.temp.eventProps.entry_type === 'time_credit') {

            E('entryType').value = 'time_credit';

            E('creditDateInput').value = event.startStr.slice(0, 10);

            E('creditMinutesInput').value =
                window.AppState.temp.eventProps.minutes || C('defaultCreditMinutes');

        } else {

            E('entryType').value = [
                'leave',
                'sick',
                'doctor',
                'dentist',
                'specialist'
            ].includes(window.AppState.temp.eventProps.entry_type)
                ? window.AppState.temp.eventProps.entry_type
                : 'leave';

            E('startDateInput').value = event.startStr.slice(0, 10);

            E('endDateInput').value = event.end
                ? localDate(new Date(event.end.getTime() - 86400000))
                : event.startStr.slice(0, 10);

            E('startTimeInput').value = window.AppState.temp.eventProps.start_time
                ? window.AppState.temp.eventProps.start_time.substring(0, 5)
                : C('defaultStartTime');

            E('endTimeInput').value = window.AppState.temp.eventProps.end_time
                ? window.AppState.temp.eventProps.end_time.substring(0, 5)
                : C('defaultEndTime');

            E('mode').value = window.AppState.temp.eventProps.mode || 'automatic';

            E('hours').value = window.AppState.temp.eventProps.hours || 0;

        }

        E('note').value = window.AppState.temp.eventProps.note || '';

        if (E('employeeId') && window.AppState.temp.eventProps.user_id) {
            E('employeeId').value = window.AppState.temp.eventProps.user_id;
        }

        setModeUI();
        setEntryTypeUI();

        E('errorEl').textContent = '';

        window.AppState.temp.titles = {
            leave: window.AppState.temp.isPendingRequest ? 'Verlofaanvraag' : 'Verlof aanpassen',
            sick: 'Ziekte aanpassen',
            time_credit: 'Tijd-voor-tijd aanpassen',
            doctor: 'Doktersafspraak',
            dentist: 'Tandartsafspraak',
            specialist: 'Specialistafspraak'
        };

        E('dialogTitle').textContent =
            window.AppState.temp.titles[window.AppState.temp.eventProps.entry_type] || 'Boeking aanpassen';

        if (window.AppState.temp.isPendingRequest) {

            E('deleteButton').textContent = 'Aanvraag verwijderen';
            E('deleteButton').classList.remove('hidden');

        } else {

            E('deleteButton').textContent = 'Boeking verwijderen';
            E('deleteButton').classList.remove('hidden');

        }

        E('dialog').showModal();

    }

    /*
    |--------------------------------------------------------------------------
    | Kalender aanmaken
    |--------------------------------------------------------------------------
    */

    window.AppState.calendar = new FullCalendar.Calendar(E('calendar'), {

        locale: C('locale'),
        firstDay: C('weekStart'),
        initialView: C('calendarView'),
        height: C('calendarHeight'),

        headerToolbar: {
            left: 'prev,next today',
            center: 'title',
            right: 'dayGridMonth,timeGridWeek,listMonth'
        },

        buttonText: {
            today: 'Vandaag',
            month: 'Maand',
            week: 'Week',
            list: 'Lijst'
        },

        selectable: true,
        selectMirror: true,

        datesSet: (info) => {

            window.AppState.currentBalanceYear =
                info.view.calendar.getDate().getFullYear();

            updateBalance(window.AppState.currentBalanceYear);

            loadPayoutHistory(window.AppState.currentBalanceYear);

        },

        events: async (info, success, failure) => {

            try {

                success(await request(
                    `${C('apiUrl')}?start=${encodeURIComponent(info.startStr.slice(0, 10))}&end=${encodeURIComponent(info.endStr.slice(0, 10))}`
                ));

            } catch (err) {

                failure(err);

            }

        },

        select: (info) => {

            window.AppState.temp.end = new Date(info.end);

            window.AppState.temp.end.setDate(
                window.AppState.temp.end.getDate() - 1
            );

            openNew(
                info.startStr.slice(0, 10),
                localDate(window.AppState.temp.end)
            );

            window.AppState.calendar.unselect();

        },

        dateClick: (info) => {

            openNew(info.dateStr, info.dateStr);

        },

        eventClick: (info) => {

            window.AppState.temp.eventProps = info.event.extendedProps || {};

            if (window.AppState.temp.eventProps.holiday) return;

            if (
                (
                    window.AppState.temp.eventProps.pending_request ||
                    window.AppState.temp.eventProps.request_status === 'pending'
                ) &&
                C('isAdmin')
            ) {

                alert('Deze aanvraag wacht nog op goedkeuring.');

                return;

            }

            openEdit(info.event);

        },

        eventDidMount: (info) => {

            if (info.event.extendedProps.holiday) {
                info.el.title = info.event.title;
                return;
            }

            window.AppState.temp.eventProps = info.event.extendedProps || {};

            window.AppState.temp.type = window.AppState.temp.eventProps.entry_type;

            if (window.AppState.temp.eventProps.pending_request) {

                info.el.classList.add('pending-request-event');

                info.el.title =
                    'Deze aanvraag wacht op goedkeuring. Klik om te bekijken en eventueel te verwijderen.';

            }

            if (window.AppState.temp.type === 'time_credit') {
                info.el.classList.add('time-credit-event');
                return;
            }

            if (window.AppState.temp.type === 'sick') {
                info.el.classList.add('sick-event');
                return;
            }

            if (window.AppState.temp.type === 'doctor') {
                info.el.classList.add('doctor-event');
                return;
            }

            if (window.AppState.temp.type === 'dentist') {
                info.el.classList.add('dentist-event');
                return;
            }

            if (window.AppState.temp.type === 'specialist') {
                info.el.classList.add('specialist-event');
            }

        }

    });

    window.AppState.calendar.render();

    /*
    |--------------------------------------------------------------------------
    | Knoppen voor boekingen
    |--------------------------------------------------------------------------
    */

    if (E('addLeave')) {

        E('addLeave').addEventListener(
            'click',
            () => openNew()
        );

    }

    if (E('closeDialog')) {

        E('closeDialog').addEventListener(
            'click',
            () => E('dialog').close()
        );

    }

    if (E('cancelDialog')) {

        E('cancelDialog').addEventListener(
            'click',
            () => E('dialog').close()
        );

    }

    /*
    |--------------------------------------------------------------------------
    | Knoppen voor uitbetalingen
    |--------------------------------------------------------------------------
    */

    if (E('addPayout') && E('payoutDialog')) {

        E('addPayout').addEventListener(
            'click',
            openPayoutDialog
        );

    }

    if (E('closePayoutDialog') && E('payoutDialog')) {

        E('closePayoutDialog').addEventListener(
            'click',
            () => E('payoutDialog').close()
        );

    }

    if (E('cancelPayoutDialog') && E('payoutDialog')) {

        E('cancelPayoutDialog').addEventListener(
            'click',
            () => E('payoutDialog').close()
        );

    }

    if (E('payoutEmployeeInput')) {

        E('payoutEmployeeInput').addEventListener('change', () => {

            loadPayoutHistory(window.AppState.currentBalanceYear);

        });

    }

    /*
    |--------------------------------------------------------------------------
    | Boeking opslaan
    |--------------------------------------------------------------------------
    */

    E('form').addEventListener('submit', async (event) => {

        event.preventDefault();

        E('errorEl').textContent = '';

        window.AppState.temp.type = E('entryType').value;

        window.AppState.temp.isCredit = window.AppState.temp.type === 'time_credit';
        window.AppState.temp.isSick = window.AppState.temp.type === 'sick';

        window.AppState.temp.isAppointment = [
            'doctor',
            'dentist',
            'specialist'
        ].includes(window.AppState.temp.type);

        window.AppState.temp.isNonLeave =
            window.AppState.temp.isSick ||
            window.AppState.temp.isAppointment;

        window.AppState.temp.commonPayload = {
            csrf: C('csrf'),
            note: E('note').value
        };

        if (E('employeeId')) {
            window.AppState.temp.commonPayload.user_id = Number(E('employeeId').value);
        }

        window.AppState.temp.payload = null;

        if (window.AppState.temp.isCredit) {

            window.AppState.temp.minutes = Number(E('creditMinutesInput').value);

            if (
                !Number.isInteger(window.AppState.temp.minutes) ||
                window.AppState.temp.minutes < C('minCreditMinutes')
            ) {

                E('errorEl').textContent =
                    `Tijd-voor-tijd moet minimaal ${C('minCreditMinutes')} minuten zijn.`;

                return;

            }

            if (!E('creditDateInput').value) {

                E('errorEl').textContent =
                    'Vul een datum in voor tijd-voor-tijd.';

                return;

            }

            window.AppState.temp.payload = {

                ...window.AppState.temp.commonPayload,

                action: 'save_credit',
                id: E('leaveId').value,
                work_date: E('creditDateInput').value,
                minutes: window.AppState.temp.minutes

            };

        } else {

            window.AppState.temp.payload = {

                ...window.AppState.temp.commonPayload,

                action: window.AppState.editingRequestId
                    ? 'update_request'
                    : 'save',

                id: Number(E('leaveId').value || 0),

                booking_type: window.AppState.temp.type,

                start_date: E('startDateInput').value,

                end_date: E('endDateInput').value,

                start_time: E('startTimeInput').value,

                end_time: E('endTimeInput').value,

                calculation_mode: window.AppState.temp.isNonLeave
                    ? 'automatic'
                    : E('mode').value,

                hours: window.AppState.temp.isNonLeave
                    ? 0
                    : E('hours').value

            };

            if (window.AppState.editingRequestId) {
                window.AppState.temp.payload.request_id = window.AppState.editingRequestId;
            }

        }

        try {

            window.AppState.temp.saveData = await request(C('apiUrl'), {

                method: 'POST',

                headers: {
                    'Content-Type': 'application/json'
                },

                body: JSON.stringify(window.AppState.temp.payload)

            });

            E('dialog').close();

            window.AppState.editingRequestId = null;

            if (window.AppState.temp.saveData.pending) {

                window.AppState.calendar.refetchEvents();

                await loadNotifications();

                await updateBalance(window.AppState.currentBalanceYear);

                return;

            }

            window.AppState.calendar.refetchEvents();

            await updateBalance(window.AppState.currentBalanceYear);

            await loadNotifications();

        } catch (err) {

            E('errorEl').textContent = err.message;

        }

    });

    /*
    |--------------------------------------------------------------------------
    | Boeking of aanvraag verwijderen
    |--------------------------------------------------------------------------
    */

    E('deleteButton').addEventListener('click', async () => {

        window.AppState.temp.isPendingRequest =
            Boolean(window.AppState.editingRequestId);

        if (window.AppState.temp.isPendingRequest) {

            window.AppState.temp.confirmed = await showConfirmDialog(
                'Weet je zeker dat je deze aanvraag wilt verwijderen? Deze actie kan niet ongedaan worden gemaakt.'
            );

            if (!window.AppState.temp.confirmed) {
                return;
            }

        } else {

            if (!confirm('Weet je zeker dat je deze boeking wilt verwijderen?')) {
                return;
            }

        }

        window.AppState.temp.id = E('leaveId').value;

        window.AppState.temp.isCredit = E('entryType').value === 'time_credit';

        try {

            if (window.AppState.temp.isPendingRequest) {

                await request(C('apiUrl'), {

                    method: 'POST',

                    headers: {
                        'Content-Type': 'application/json'
                    },

                    body: JSON.stringify({

                        action: 'delete_request',
                        request_id: window.AppState.editingRequestId,
                        csrf: C('csrf')

                    })

                });

            } else {

                await request(C('apiUrl'), {

                    method: 'POST',

                    headers: {
                        'Content-Type': 'application/json'
                    },

                    body: JSON.stringify({

                        action: window.AppState.temp.isCredit ? 'delete_credit' : 'delete',
                        id: window.AppState.temp.id,
                        csrf: C('csrf')

                    })

                });

            }

            E('dialog').close();

            window.AppState.editingRequestId = null;

            window.AppState.calendar.refetchEvents();

            await updateBalance(window.AppState.currentBalanceYear);

            await loadNotifications();

        } catch (err) {

            E('errorEl').textContent = err.message;

        }

    });

});
