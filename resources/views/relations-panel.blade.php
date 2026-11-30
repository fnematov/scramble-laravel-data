@php($relationsByOperation = \Fnematov\ScrambleLaravelData\Support\Relations\RelationsPanel::operations($spec))
@if($relationsByOperation !== [])
<style{{ $nonce }}>#scramble-relations{position:fixed;right:16px;bottom:16px;z-index:50;max-width:min(420px,calc(100vw - 32px));max-height:70vh;overflow:auto;font:13px/1.45 system-ui,sans-serif;background:#fff;color:#111;border:1px solid #d0d4da;border-radius:8px;box-shadow:0 6px 24px rgba(0,0,0,.12)}
#scramble-relations[hidden]{display:none}
#scramble-relations summary{cursor:pointer;padding:8px 12px;font-weight:600}
#scramble-relations summary span{font-weight:400;color:#5b6270}
#scramble-relations section{padding:4px 12px 8px;border-top:1px solid #eceef1}
#scramble-relations p{margin:4px 0 0;color:#5b6270;font-size:11px;text-transform:uppercase;letter-spacing:.04em}
#scramble-relations ul{margin:2px 0;padding-left:18px}
#scramble-relations a{color:#2457c5}
@media (prefers-color-scheme:dark){#scramble-relations{background:#16181d;color:#e6e8eb;border-color:#2c3038}#scramble-relations section{border-color:#2c3038}#scramble-relations p,#scramble-relations summary span{color:#9aa1ad}#scramble-relations a{color:#7aa7ff}}</style>
<aside id="scramble-relations" aria-label="Endpoint relations" hidden>
    <details>
        <summary>Relations <span data-relations-title></span></summary>
        <section data-relations-list></section>
    </details>
</aside>
<script{{ $nonce }}>
    function scrambleRelationsPanel(operations, panel) {
        const list = panel.querySelector('[data-relations-list]');
        const title = panel.querySelector('[data-relations-title]');
        const titles = {input_from: 'Input from', used_by: 'Used by', next: 'Next', before: 'Before'};
        const anchor = {{ \Illuminate\Support\Js::from(\Fnematov\ScrambleLaravelData\Support\Relations\OperationAnchor::FABRIC) }};

        function openOperation() {
            const route = window.location.hash;

            if (!route.startsWith(anchor)) {
                return null;
            }

            try {
                const id = decodeURIComponent(route.slice(anchor.length));

                return Object.prototype.hasOwnProperty.call(operations, id) ? operations[id] : null;
            } catch {
                return null;
            }
        }

        function operationLink(operationId) {
            const link = document.createElement('a');
            link.href = anchor + encodeURIComponent(operationId);
            link.textContent = operationId;

            return link;
        }

        function group(label, rows) {
            if (!rows.length) {
                return;
            }

            const heading = document.createElement('p');
            heading.textContent = label;
            const items = document.createElement('ul');
            items.append(...rows);
            list.append(heading, items);
        }

        function relationRow(key, entry) {
            const row = document.createElement('li');

            if (entry.field) {
                const field = document.createElement('code');
                field.textContent = entry.field;
                row.append(field, ' ');
            }

            if (entry.user_input) {
                row.append('user input');
            }

            if (entry.operationId) {
                row.append(key === 'input_from' ? '← ' : '', operationLink(entry.operationId));
            }

            if (entry.path) {
                row.append(' ' + entry.path);
            }

            if (entry.why || entry.note) {
                row.append(' — ' + (entry.why || entry.note));
            }

            if (entry.inferred) {
                row.append(' (inferred)');
            }

            return row;
        }

        function linkRow(entry) {
            const row = document.createElement('li');
            const name = document.createElement('code');
            name.textContent = entry.name;
            row.append(name, ' ' + entry.status + ' → ');
            row.append(entry.operationId ? operationLink(entry.operationId) : (entry.operationRef || ''));

            if (entry.description) {
                row.append(' — ' + entry.description);
            }

            return row;
        }

        function render() {
            const operation = openOperation();
            list.replaceChildren();
            panel.hidden = !operation;

            if (!operation) {
                return;
            }

            title.textContent = operation.label;

            for (const [key, label] of Object.entries(titles)) {
                group(label, (operation.relations[key] || []).map((entry) => relationRow(key, entry)));
            }

            group('Links', operation.links.map(linkRow));
        }

        function rendersAfter(navigate) {
            return function (...args) {
                const result = navigate.apply(this, args);
                render();

                return result;
            };
        }

        history.pushState = rendersAfter(history.pushState);
        history.replaceState = rendersAfter(history.replaceState);
        window.addEventListener('hashchange', render);
        window.addEventListener('popstate', render);
        render();
    }

    scrambleRelationsPanel({!! json_encode($relationsByOperation, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) !!}, document.getElementById('scramble-relations'));
</script>
@endif
