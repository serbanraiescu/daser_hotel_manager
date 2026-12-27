(() => {
    'use strict';

    function init(root) {
        const form = root.querySelector('form');
        const guests = root.querySelector('[data-stay-guests]');
        const summary = guests.querySelector('summary');
        const party = root.querySelector('[data-stay-party]');
        const childCount = root.querySelector('[data-stay-children]');
        const allocation = root.querySelector('[data-stay-allocation]');
        const roomAdults = root.querySelector('[data-stay-room-adults]');
        const roomHint = root.querySelector('[data-stay-allocation-hint]');
        const children = root.querySelector('[data-stay-child-ages]');
        const done = root.querySelector('[data-stay-done]');
        const group = root.querySelector('[data-stay-group]');
        const split = root.querySelector('[data-stay-split]');
        const { checkin, checkout, adults, preferred_rooms: rooms, ages: csv } = form.elements;

        const initial = JSON.parse(root.dataset.allocation || '{}');
        const state = {
            adults: Number(adults.value),
            rooms: Number(rooms.value),
            ages: csv.value ? csv.value.split(',').map(age => age.trim()) : [],
            roomAdults: initial.roomAdults?.map(Number) || [],
            childRooms: initial.childRooms?.map(Number) || [],
        };
        const validRoom = value => Number.isInteger(value) && value >= 1 && value <= state.rooms;
        const manualChildRooms = new Set(state.childRooms.flatMap((room, index) => validRoom(room) ? [index] : []));
        const plural = (count, singular, pluralValue) => count === 1 ? singular : pluralValue;
        const clamp = (value, min, max, fallback) => Number.isFinite(value)
            ? Math.min(max, Math.max(min, Math.trunc(value)))
            : fallback;

        function dates() {
            if (!checkin.value) return;
            const following = new Date(checkin.value + 'T00:00:00Z');
            if (!Number.isFinite(following.getTime())) return;
            following.setUTCDate(following.getUTCDate() + 1);
            checkout.min = following.toISOString().slice(0, 10);
            if (checkout.value && checkout.value < checkout.min) checkout.value = checkout.min;
        }

        function balancedAdults() {
            return Array.from({ length: state.rooms }, (_, index) =>
                Math.floor(state.adults / state.rooms) + (index < state.adults % state.rooms ? 1 : 0));
        }

        function balancedChildren(count) {
            const occupancy = state.roomAdults.map(value => Number.isFinite(value) ? value : 0);
            const assigned = Array(count).fill(0);
            for (const index of manualChildRooms) {
                const room = state.childRooms[index];
                if (index >= count || !validRoom(room)) {
                    manualChildRooms.delete(index);
                    continue;
                }
                assigned[index] = room;
                occupancy[room - 1]++;
            }
            return assigned.map(room => {
                if (room) return room;
                const lowest = occupancy.reduce((best, total, index) => total < occupancy[best] ? index : best, 0);
                occupancy[lowest]++;
                return lowest + 1;
            });
        }

        function field(label, control) {
            const field = document.createElement('label');
            field.className = 'aq-stay-search__field';
            const caption = document.createElement('span');
            caption.textContent = label;
            field.append(caption, control);
            return field;
        }

        function option(value, label) {
            const item = document.createElement('option');
            item.value = value;
            item.textContent = label;
            return item;
        }

        function updateAllocationValidity() {
            const rows = [...roomAdults.querySelectorAll('input')];
            if (!rows.length) return;
            state.roomAdults = rows.map(row => row.valueAsNumber);
            const total = state.roomAdults.reduce((sum, value) => sum + (Number.isFinite(value) ? value : 0), 0);
            const message = total === state.adults ? '' : 'Repartizează toți adulții în camere.';
            rows[0].setCustomValidity(message);
            roomHint.textContent = `${total} din ${state.adults} adulți repartizați.`;
        }

        function renderAdults() {
            roomAdults.replaceChildren();
            allocation.hidden = state.rooms < 2;
            if (allocation.hidden) return;
            state.roomAdults.forEach((value, index) => {
                const control = document.createElement('input');
                control.type = 'number';
                control.name = 'room_adults[]';
                control.min = '1';
                control.max = String(state.adults - state.rooms + 1);
                control.step = '1';
                control.required = true;
                control.value = String(value);
                control.addEventListener('input', updateAllocationValidity);
                roomAdults.append(field(`Camera ${index + 1}`, control));
            });
            updateAllocationValidity();
        }

        function syncAges() {
            csv.value = state.ages.join(',');
        }

        function renderChildren() {
            children.replaceChildren();
            state.ages.forEach((age, index) => {
                const row = document.createElement('div');
                row.className = 'aq-stay-search__child';
                const ageSelect = document.createElement('select');
                ageSelect.required = true;
                ageSelect.dataset.stayAge = String(index);
                ageSelect.append(option('', 'Alege vârsta'));
                for (let value = 0; value < 18; value++) {
                    ageSelect.append(option(String(value), value === 0 ? 'Sub 1 an' : value + (value === 1 ? ' an' : ' ani')));
                }
                ageSelect.value = age;
                ageSelect.addEventListener('change', () => {
                    state.ages[index] = ageSelect.value;
                    syncAges();
                });
                row.append(field(`Vârsta copilului ${index + 1}`, ageSelect));
                if (state.rooms > 1) {
                    const roomSelect = document.createElement('select');
                    roomSelect.name = 'child_room[]';
                    for (let room = 1; room <= state.rooms; room++) {
                        roomSelect.append(option(String(room), `Camera ${room}`));
                    }
                    roomSelect.value = String(state.childRooms[index]);
                    roomSelect.addEventListener('change', () => {
                        state.childRooms[index] = Number(roomSelect.value);
                        manualChildRooms.add(index);
                    });
                    row.append(field(`Copilul ${index + 1} stă în`, roomSelect));
                }
                children.append(row);
            });
            syncAges();
        }

        function updateCounts(forceRooms = false) {
            const previousAdults = state.adults;
            const previousRooms = state.rooms;
            state.adults = clamp(adults.valueAsNumber, 1, 26, 2);
            state.rooms = clamp(rooms.valueAsNumber, 1, Math.min(13, state.adults), 1);
            const count = clamp(childCount.valueAsNumber, 0, 26, 0);
            if (state.rooms === 1 && state.adults >= 2 && (count > 20 || state.adults > 20)) {
                state.rooms = 2;
            }
            childCount.setCustomValidity(count > 20 && state.adults < 2 ? 'Pentru acest grup, adaugă cel puțin un adult în fiecare cameră.' : '');
            const roomChanged = previousRooms !== state.rooms;
            const childCountChanged = count !== state.ages.length;
            if (adults.valueAsNumber !== state.adults) adults.value = String(state.adults);
            rooms.max = String(Math.min(13, state.adults));
            if (rooms.valueAsNumber !== state.rooms) rooms.value = String(state.rooms);
            if (childCount.valueAsNumber !== count) childCount.value = String(count);
            state.ages = Array.from({ length: count }, (_, index) => state.ages[index] ?? '');
            if (roomChanged || previousAdults !== state.adults || state.roomAdults.length !== state.rooms) {
                state.roomAdults = balancedAdults();
            }
            const guestChanged = roomChanged || previousAdults !== state.adults || childCountChanged;
            if (forceRooms || guestChanged) state.childRooms = balancedChildren(count);
            if (forceRooms || roomChanged || previousAdults !== state.adults) renderAdults();
            if (forceRooms || guestChanged) renderChildren();
            party.textContent = [
                `${state.adults} ${plural(state.adults, 'adult', 'adulți')}`,
                `${state.rooms} ${plural(state.rooms, 'cameră', 'camere')}`,
                ...(count ? [`${count} ${plural(count, 'copil', 'copii')}`] : []),
            ].join(' · ');
            group.hidden = state.rooms > 1 || state.adults < 2;
        }

        if (state.roomAdults.length !== state.rooms ||
            state.roomAdults.some(value => !Number.isInteger(value) || value < 1) ||
            state.roomAdults.reduce((sum, value) => sum + value, 0) !== state.adults) {
            state.roomAdults = balancedAdults();
        }
        root.querySelector('[data-stay-child-field]').hidden = false;
        root.querySelector('[data-stay-ages-fallback]').hidden = true;
        csv.type = 'hidden';
        done.hidden = false;
        updateCounts(true);
        dates();

        checkin.addEventListener('change', dates);
        [adults, rooms, childCount].forEach(input => {
            input.addEventListener('change', () => updateCounts());
            input.addEventListener('keydown', event => {
                if (event.key === 'Enter') updateCounts();
            });
        });
        childCount.addEventListener('input', () => {
            if (Number.isInteger(childCount.valueAsNumber) && childCount.validity.valid) updateCounts();
        });
        split.addEventListener('click', () => {
            rooms.value = '2';
            updateCounts();
            guests.open = true;
            rooms.focus();
        });
        done.addEventListener('click', () => {
            updateCounts();
            const invalid = guests.querySelector(':invalid');
            if (invalid) {
                invalid.reportValidity();
                return;
            }
            guests.open = false;
            summary.focus();
        });
        form.addEventListener('invalid', event => {
            if (guests.contains(event.target)) guests.open = true;
        }, true);
        form.addEventListener('submit', () => {
            syncAges();
        });
        root.addEventListener('keydown', event => {
            if (event.key !== 'Escape' || !guests.open) return;
            guests.open = false;
            summary.focus();
        });
        document.addEventListener('pointerdown', event => {
            if (guests.open && !root.contains(event.target)) guests.open = false;
        });
    }

    function start() {
        document.querySelectorAll('[data-aq-stay-search]').forEach(init);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start, { once: true });
    } else {
        start();
    }
})();
