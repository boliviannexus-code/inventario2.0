import test from 'node:test';
import assert from 'node:assert/strict';
import {formulationChoices} from '../../resources/js/medicine-formulations.js';

const forms = id => ({1: 'Tableta', 2: 'Cápsula'})[id];
const strengths = id => ({10: '500 mg', 20: '125 mg'})[id];
const liname = [['Activo A', 1, 10, 'ATQ']];
const own = {id: 9, form: 2, components: [{ingredient: 'Activo A', concentration_id: 10}]};

test('combina fuentes, conserva el ID registrado y evita sugerencias duplicadas', () => {
    const saved = [own, {...own, id: 8, form: 1}];
    const choices = formulationChoices([' ACTIVO  A '], saved, liname, forms, strengths);
    assert.deepEqual(choices.map(item => [item.text, item.id]), [
        ['Tableta 500 mg — LINAME', 8], ['Cápsula 500 mg — Propio', 9],
    ]);
});

test('una sugerencia LINAME sin registro local conserva ATQ y no envía un ID ficticio', () => {
    const [choice] = formulationChoices(['Activo A'], [], liname, forms, strengths);
    assert.equal(choice.id, '');
    assert.equal(choice.components[0].atq, 'ATQ');
});

test('una combinación exige los mismos principios y conserva el orden del formulario', () => {
    const saved = [{...own, components: [...own.components, {ingredient: 'Activo B', concentration_id: 20}]}];
    const options = names => formulationChoices(names, saved, liname, forms, strengths);
    assert.deepEqual(options(['Activo B']), []);
    assert.deepEqual(options(['Activo A', '']), []);
    const choices = options(['Activo B', 'Activo A']);
    assert.equal(choices.length, 1);
    assert.deepEqual(choices[0].components.map(c => c.concentration_id), [20, 10]);
});
