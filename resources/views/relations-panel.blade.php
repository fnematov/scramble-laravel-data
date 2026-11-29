@if(\Fnematov\ScrambleLaravelData\Support\Relations\RelationsPanel::present($spec))
<style{{ $nonce }}>#scramble-relations{position:fixed;right:16px;bottom:16px;z-index:50;max-width:min(420px,calc(100vw - 32px));max-height:70vh;overflow:auto;font:13px/1.45 system-ui,sans-serif;background:#fff;color:#111;border:1px solid #d0d4da;border-radius:8px;box-shadow:0 6px 24px rgba(0,0,0,.12)}
#scramble-relations summary{cursor:pointer;padding:8px 12px;font-weight:600}
#scramble-relations section{padding:4px 12px 8px;border-top:1px solid #eceef1}
#scramble-relations h4{margin:6px 0 2px;font-size:12px}
#scramble-relations p{margin:4px 0 0;color:#5b6270;font-size:11px;text-transform:uppercase;letter-spacing:.04em}
#scramble-relations ul{margin:2px 0;padding-left:18px}
#scramble-relations a{color:#2457c5}
@media (prefers-color-scheme:dark){#scramble-relations{background:#16181d;color:#e6e8eb;border-color:#2c3038}#scramble-relations section{border-color:#2c3038}#scramble-relations p{color:#9aa1ad}#scramble-relations a{color:#7aa7ff}}</style>
<aside id="scramble-relations" aria-label="Endpoint relations">
    <details>
        <summary>Relations</summary>
        <div data-relations-list></div>
    </details>
</aside>
<script{{ $nonce }}>
    function scrambleRelationsPanel(spec, list) {
        const titles = {input_from: 'Input from', used_by: 'Used by', next: 'Next', before: 'Before'};

        for (const [path, item] of Object.entries(spec.paths || {})) {
            for (const [method, operation] of Object.entries(item || {})) {
                const relations = operation && operation['x-relations'];

                if (!relations) {
                    continue;
                }

                const section = document.createElement('section');
                const heading = document.createElement('h4');
                heading.textContent = method.toUpperCase() + ' ' + path;
                section.append(heading);

                for (const [key, title] of Object.entries(titles)) {
                    const entries = relations[key] || [];

                    if (!entries.length) {
                        continue;
                    }

                    const label = document.createElement('p');
                    label.textContent = title;
                    const items = document.createElement('ul');

                    for (const entry of entries) {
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
                            const link = document.createElement('a');
                            link.href = '#/operations/' + encodeURIComponent(entry.operationId);
                            link.textContent = entry.operationId;
                            row.append(key === 'input_from' ? '← ' : '', link);
                        }

                        if (entry.path) {
                            row.append(' ' + entry.path);
                        }

                        if (entry.why) {
                            row.append(' — ' + entry.why);
                        }

                        if (entry.inferred) {
                            row.append(' (inferred)');
                        }

                        items.append(row);
                    }

                    section.append(label, items);
                }

                list.append(section);
            }
        }
    }

    scrambleRelationsPanel(JSON.parse(specificationString), document.querySelector('#scramble-relations [data-relations-list]'));
</script>
@endif
