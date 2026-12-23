const normalize = name => name.trim().replace(/\s+/gu, ' ').toLowerCase();

export function formulationChoices(ingredients, saved, medicines, formName, strengthName) {
    const names = ingredients.map(normalize);
    if (!names.length || names.some(name => !name) || new Set(names).size !== names.length) return [];

    const choices = new Map();
    function add(item, official) {
        if (item.components.length !== names.length) return;
        const components = names.map(name => item.components.find(c => normalize(c.ingredient) === name));
        if (components.some(c => !c?.concentration_id)) return;
        const form = formName(item.form);
        const strengths = components.map(c => strengthName(c.concentration_id));
        if (!form || strengths.some(value => !value)) return;
        const key = [item.form, ...components.map(c => c.concentration_id)].join(':');
        const existing = choices.get(key);
        const source = official || existing?.official ? 'LINAME' : 'Propio';
        const details = strengths.map((value, i) => names.length > 1 ? ingredients[i] + ' ' + value : value);
        choices.set(key, {
            value: key, text: form + ' ' + details.join(' + ') + ' — ' + source,
            official: source === 'LINAME', form: item.form, components,
            id: item.id ?? existing?.id ?? '',
        });
    }
    if (names.length === 1) {
        for (const [ingredient, form, concentration_id, atq] of medicines) {
            if (normalize(ingredient) === names[0]) add({form, components: [{ingredient, concentration_id, atq}]}, true);
        }
    }
    // Prefer the saved ID so the server can reuse the company's formulation.
    for (const item of saved) add(item, Boolean(item.liname_code));
    return [...choices.values()];
}
