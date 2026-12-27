<?php
defined('ABSPATH') || exit;

function aq_booking_search_form(array $stay = [], bool $home = false): void {
    $today = new DateTimeImmutable('today', new DateTimeZone('Europe/Bucharest'));
    $dateBounds = [
        'checkin' => [$today->format('Y-m-d'), $today->modify('+298 days')->format('Y-m-d')],
        'checkout' => [$today->modify('+1 day')->format('Y-m-d'), $today->modify('+299 days')->format('Y-m-d')],
    ];
    $adults = max(1, min(26, (int) ($stay['adults'] ?? 2)));
    $roomCount = max(1, min(13, $adults, (int) ($stay['preferred_rooms'] ?? 1)));
    $ages = array_values(is_array($stay['ages'] ?? null) ? $stay['ages'] : []);
    $rooms = is_array($stay['rooms'] ?? null) ? $stay['rooms'] : [];
    $childRooms = $stay['child_room'] ?? [];
    if (!is_array($childRooms) || count($childRooms) !== count($ages)) {
        $childRooms = [];
    }

    // Older quotes retain children by room. Restore form order by consuming the first matching age.
    if (!$childRooms && $ages && $rooms) {
        $assigned = [];
        foreach (array_values($rooms) as $index => $room) {
            foreach (($room['ages'] ?? []) as $age) {
                $assigned[(string) $age][] = $index + 1;
            }
        }
        foreach ($ages as $index => $age) {
            $childRooms[] = !empty($assigned[(string) $age]) ? array_shift($assigned[(string) $age]) : ($index % $roomCount) + 1;
        }
    }
    $allocation = [
        'roomAdults' => array_values(array_column($rooms, 'adults')),
        'childRooms' => array_values($childRooms),
    ];
    $guestLabel = sprintf(
        '%d %s · %d %s%s',
        $adults,
        $adults === 1 ? 'adult' : 'adulți',
        $roomCount,
        $roomCount === 1 ? 'cameră' : 'camere',
        $ages ? sprintf(' · %d %s', count($ages), count($ages) === 1 ? 'copil' : 'copii') : ''
    );
    ?>
    <div id="aq-stay-search" class="aq-stay-search<?php echo $home ? ' aq-stay-search--home' : ''; ?>" data-aq-stay-search
        data-allocation="<?php echo esc_attr(wp_json_encode($allocation)); ?>" tabindex="-1">
        <?php aq_booking_form_start('search'); ?>
        <div class="aq-stay-search__bar">
            <fieldset class="aq-stay-search__dates">
                <legend class="aq-stay-search__legend">Perioada sejurului</legend>
                <?php foreach (['checkin' => 'Sosire', 'checkout' => 'Plecare'] as $name => $label) :
                    [$min, $max] = $dateBounds[$name];
                    $value = is_string($stay[$name] ?? null) ? $stay[$name] : $min; ?>
                    <label class="aq-stay-search__date">
                        <span><?php echo esc_html($label); ?></span>
                        <input type="date" name="<?php echo esc_attr($name); ?>" value="<?php echo esc_attr($value); ?>"
                            min="<?php echo esc_attr($min); ?>" max="<?php echo esc_attr($max); ?>" required>
                    </label>
                <?php endforeach; ?>
            </fieldset>
            <details class="aq-stay-search__guests" data-stay-guests>
                <summary>
                    <span><span class="aq-stay-search__caption">Oaspeți și camere</span>
                        <strong data-stay-party><?php echo esc_html($guestLabel); ?></strong>
                    </span>
                </summary>
                <div class="aq-stay-search__panel">
                    <div class="aq-stay-search__counts">
                        <label class="aq-stay-search__field">
                            <span>Adulți</span>
                            <input type="number" name="adults" min="1" max="26" step="1" value="<?php echo esc_attr((string) $adults); ?>" required>
                        </label>
                        <label class="aq-stay-search__field" data-stay-child-field hidden>
                            <span>Copii</span>
                            <input type="number" data-stay-children min="0" max="26" step="1" value="<?php echo esc_attr((string) count($ages)); ?>">
                        </label>
                        <label class="aq-stay-search__field">
                            <span>Camere</span>
                            <input type="number" name="preferred_rooms" min="1" max="13" step="1" value="<?php echo esc_attr((string) $roomCount); ?>" required>
                        </label>
                    </div>
                    <label class="aq-stay-search__field aq-stay-search__fallback" data-stay-ages-fallback>
                        <span>Vârste copii, separate prin virgulă</span>
                        <input type="text" name="ages" value="<?php echo esc_attr(implode(',', $ages)); ?>" maxlength="100" inputmode="text" placeholder="Ex. 4, 8">
                    </label>
                    <div class="aq-stay-search__allocation" data-stay-allocation hidden>
                        <p>Adulți în fiecare cameră</p>
                        <div class="aq-stay-search__allocation-grid" data-stay-room-adults></div>
                        <p class="aq-stay-search__hint" data-stay-allocation-hint aria-live="polite"></p>
                    </div>
                    <div class="aq-stay-search__children" data-stay-child-ages></div>
                    <button class="aq-stay-search__done" type="button" data-stay-done hidden>Aplică</button>
                </div>
            </details>
            <button type="submit" class="aq-stay-search__submit">Verifică disponibilitatea</button>
        </div>
        <p class="aq-stay-search__group" data-stay-group hidden>
            <span>Rezervare de grup?</span>
            <button type="button" data-stay-split>Împarte în 2 camere</button>
        </p>
        </form>
    </div>
    <?php
}
