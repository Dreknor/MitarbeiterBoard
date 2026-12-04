{{--
    Optionales Symbol einer Aufgabe (Schnellauswahl aus WpAufgabe::SYMBOLE oder eigenes Zeichen).
    $modell = Alpine-Ausdruck des Formular-Objekts, z. B. 'bearbeiten' oder 'neu[fach.id]'.
--}}
<div class="wp-symbolwahl" role="group" aria-label="Symbol vor der Aufgabe">
    <span class="wp-symbolwahl-titel" title="Steht vor der Aufgabe – hilft Kindern, die noch nicht sicher lesen">Symbol</span>
    <button type="button" class="wp-symbol-knopf" :class="!{{ $modell }}.symbol && 'is-active'" @click="{{ $modell }}.symbol = ''" title="kein Symbol">–</button>
    <template x-for="s in config.aufgabenSymbole" :key="s.zeichen">
        <button type="button" class="wp-symbol-knopf" :class="{{ $modell }}.symbol === s.zeichen && 'is-active'"
                @click="{{ $modell }}.symbol = ({{ $modell }}.symbol === s.zeichen ? '' : s.zeichen)" :title="s.name" :aria-label="s.name" x-text="s.zeichen"></button>
    </template>
    <input type="text" class="wp-input wp-input-sm wp-symbol-eigenes" x-model="{{ $modell }}.symbol" maxlength="40"
           placeholder="eigenes" title="Eigenes Zeichen oder Emoji">
</div>
