(function () {
    'use strict';

    var dataEl = document.getElementById('poll-form-data');
    var root = document.getElementById('questions-root');
    if (!dataEl || !root) {
        return;
    }

    var data = JSON.parse(dataEl.textContent);
    var mode = data.mode; // full | locked | texts
    var canEditStructure = mode === 'full';
    var canReorder = mode !== 'texts';
    var state = data.questions;
    var errors = data.errors || {};

    var TYPE_LABELS = {
        single: 'Один вариант',
        multiple: 'Несколько вариантов',
        scale: 'Шкала',
        text: 'Свободный ответ'
    };
    var MIN_OPTIONS = 2;
    var MAX_OPTIONS = 6;

    // ---------- DOM-помощники (данные пользователя только через textContent/value)
    function el(tag, props, children) {
        var node = document.createElement(tag);
        Object.keys(props || {}).forEach(function (key) {
            var value = props[key];
            if (value === false || value === null || value === undefined) {
                return;
            }
            if (key === 'class') {
                node.className = value;
            } else if (key === 'text') {
                node.textContent = value;
            } else if (key.indexOf('on') === 0) {
                node.addEventListener(key.slice(2), value);
            } else {
                node.setAttribute(key, value === true ? '' : value);
            }
        });
        (children || []).forEach(function (child) {
            if (child) {
                node.appendChild(child);
            }
        });
        return node;
    }

    function hidden(name, value) {
        return el('input', {type: 'hidden', name: name, value: value === null || value === undefined ? '' : String(value)});
    }

    function button(label, title, onClick, extraClass) {
        return el('button', {
            type: 'button',
            class: 'btn btn-secondary btn-sm ' + (extraClass || ''),
            title: title,
            onclick: onClick,
            text: label
        });
    }

    function errs(path) {
        return (errors[path] || []).map(function (message) {
            return el('div', {class: 'field-error', text: message});
        });
    }

    function labelled(text, control) {
        return el('div', null, [el('label', {text: text}), control]);
    }

    // ---------- действия над состоянием
    function resetErrors() {
        errors = {}; // индексы изменились, старые ошибки больше не привязаны к полям
    }

    function ensureOptions(q) {
        while (q.options.length < MIN_OPTIONS) {
            q.options.push({id: null, text: ''});
        }
    }

    function clampChoices(q) {
        var count = q.options.length;
        if (q.max_choices !== '' && Number(q.max_choices) > count) {
            q.max_choices = String(count);
        }
        if (q.min_choices !== '' && q.max_choices !== '' && Number(q.min_choices) > Number(q.max_choices)) {
            q.min_choices = q.max_choices;
        }
    }

    function applyTypeDefaults(q) {
        if (q.type === 'single' || q.type === 'multiple') {
            ensureOptions(q);
        }
        if (q.type === 'multiple') {
            if (q.min_choices === '') {
                q.min_choices = '1';
            }
            if (q.max_choices === '') {
                q.max_choices = String(Math.min(q.options.length, 2));
            }
            clampChoices(q);
        }
        if (q.type === 'scale' && !q.scale_max) {
            q.scale_max = '5';
        }
    }

    function addQuestion() {
        state.push({
            id: null, type: 'single', text: '', is_required: true,
            min_choices: '', max_choices: '', scale_max: '5',
            options: [{id: null, text: ''}, {id: null, text: ''}]
        });
        resetErrors();
        render();
        var cards = root.querySelectorAll('.q-card');
        var input = cards[cards.length - 1].querySelector('input[type=text]');
        if (input) {
            input.focus();
        }
    }

    function removeQuestion(i) {
        if (window.confirm('Удалить вопрос №' + (i + 1) + '?')) {
            state.splice(i, 1);
            resetErrors();
            render();
        }
    }

    function moveQuestion(i, delta) {
        var j = i + delta;
        if (j < 0 || j >= state.length) {
            return;
        }
        var tmp = state[i];
        state[i] = state[j];
        state[j] = tmp;
        resetErrors();
        render();
    }

    function addOption(q) {
        if (q.options.length < MAX_OPTIONS) {
            q.options.push({id: null, text: ''});
            resetErrors();
            render();
        }
    }

    function removeOption(q, j) {
        if (q.options.length > MIN_OPTIONS) {
            q.options.splice(j, 1);
            clampChoices(q);
            resetErrors();
            render();
        }
    }

    // ---------- отрисовка
    function renderQuestion(q, i) {
        var prefix = 'questions[' + i + ']';
        var path = 'questions.' + i;

        var head = el('div', {class: 'q-head'}, [
            el('strong', {text: 'Вопрос № ' + (i + 1)}),
            el('span', {class: 'spacer'}),
            canReorder && i > 0 ? button('↑', 'Выше', function () { moveQuestion(i, -1); }) : null,
            canReorder && i < state.length - 1 ? button('↓', 'Ниже', function () { moveQuestion(i, 1); }) : null,
            canEditStructure && state.length > 1
                ? button('Удалить вопрос', 'Удалить вопрос', function () { removeQuestion(i); }, 'btn-danger')
                : null
        ]);

        var children = [head].concat(errs(path));

        if (q.id) {
            children.push(hidden(prefix + '[id]', q.id));
        }

        // тип
        if (canEditStructure) {
            var select = el('select', {
                name: prefix + '[type]',
                onchange: function (e) {
                    q.type = e.target.value;
                    applyTypeDefaults(q);
                    resetErrors();
                    render();
                }
            }, Object.keys(TYPE_LABELS).map(function (type) {
                return el('option', {value: type, selected: q.type === type, text: TYPE_LABELS[type]});
            }));
            children.push(labelled('Тип вопроса', select));
        } else {
            children.push(hidden(prefix + '[type]', q.type));
            children.push(el('div', {class: 'muted', text: 'Тип: ' + TYPE_LABELS[q.type]}));
        }
        children = children.concat(errs(path + '.type'));

        // текст вопроса
        children.push(labelled('Вопрос', el('input', {
            type: 'text', name: prefix + '[text]', value: q.text, maxlength: 255,
            oninput: function (e) { q.text = e.target.value; }
        })));
        children = children.concat(errs(path + '.text'));

        // обязательность
        if (canEditStructure) {
            children.push(hidden(prefix + '[is_required]', '0'));
            children.push(el('label', {class: 'checkbox-label'}, [
                el('input', {
                    type: 'checkbox', name: prefix + '[is_required]', value: '1', checked: !!q.is_required,
                    onchange: function (e) { q.is_required = e.target.checked; }
                }),
                el('span', {text: 'Обязательный вопрос'})
            ]));
        } else {
            children.push(hidden(prefix + '[is_required]', q.is_required ? '1' : '0'));
            children.push(el('div', {class: 'muted', text: 'Обязательный: ' + (q.is_required ? 'да' : 'нет')}));
        }
        children = children.concat(errs(path + '.is_required'));

        // параметры по типу
        if (q.type === 'multiple') {
            if (canEditStructure) {
                children.push(el('div', {class: 'row'}, [
                    labelled('Минимум выбранных', el('input', {
                        type: 'number', name: prefix + '[min_choices]', value: q.min_choices, min: 1, max: q.options.length,
                        oninput: function (e) { q.min_choices = e.target.value; }
                    })),
                    labelled('Максимум выбранных', el('input', {
                        type: 'number', name: prefix + '[max_choices]', value: q.max_choices, min: 1, max: q.options.length,
                        oninput: function (e) { q.max_choices = e.target.value; }
                    }))
                ]));
            } else {
                children.push(hidden(prefix + '[min_choices]', q.min_choices));
                children.push(hidden(prefix + '[max_choices]', q.max_choices));
                children.push(el('div', {class: 'muted', text: 'Выбрать от ' + q.min_choices + ' до ' + q.max_choices}));
            }
            children = children.concat(errs(path + '.min_choices'), errs(path + '.max_choices'));
        }

        if (q.type === 'scale') {
            if (canEditStructure) {
                children.push(labelled('Шкала от 1 до', el('select', {
                    name: prefix + '[scale_max]',
                    onchange: function (e) { q.scale_max = e.target.value; }
                }, ['5', '10'].map(function (n) {
                    return el('option', {value: n, selected: String(q.scale_max) === n, text: n});
                }))));
            } else {
                children.push(hidden(prefix + '[scale_max]', q.scale_max));
                children.push(el('div', {class: 'muted', text: 'Шкала от 1 до ' + q.scale_max}));
            }
            children = children.concat(errs(path + '.scale_max'));
        }

        // варианты ответа
        if (q.type === 'single' || q.type === 'multiple') {
            children.push(el('label', {text: 'Варианты ответа'}));
            q.options.forEach(function (option, j) {
                var optPrefix = prefix + '[options][' + j + ']';
                var optPath = path + '.options.' + j;
                var row = el('div', {class: 'opt-row'}, [
                    option.id ? hidden(optPrefix + '[id]', option.id) : null,
                    el('input', {
                        type: 'text', name: optPrefix + '[text]', value: option.text, maxlength: 128,
                        placeholder: 'Вариант ответа',
                        oninput: function (e) { option.text = e.target.value; }
                    }),
                    canEditStructure && q.options.length > MIN_OPTIONS
                        ? button('✕', 'Удалить вариант', function () { removeOption(q, j); })
                        : null
                ]);
                children.push(row);
                children = children.concat(errs(optPath + '.text'), errs(optPath), errs(optPath + '.id'));
            });
            children = children.concat(errs(path + '.options'));

            if (canEditStructure && q.options.length < MAX_OPTIONS) {
                children.push(button('+ Добавить вариант', 'Добавить вариант', function () { addOption(q); }));
            }
        }

        return el('div', {class: 'q-card'}, children);
    }

    function render() {
        root.replaceChildren.apply(root, state.map(renderQuestion));
    }

    var addButton = document.getElementById('add-question');
    if (addButton) {
        addButton.addEventListener('click', addQuestion);
    }

    render();
})();