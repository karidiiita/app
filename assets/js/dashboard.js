const ctxProto = CanvasRenderingContext2D.prototype;
const textBaselineDescriptor = Object.getOwnPropertyDescriptor(ctxProto, 'textBaseline');
if (textBaselineDescriptor && textBaselineDescriptor.set) {
    const originalSetter = textBaselineDescriptor.set;
    Object.defineProperty(ctxProto, 'textBaseline', {
        set(value) {
            originalSetter.call(this, value === 'alphabetical' ? 'alphabetic' : value);
        },
        get: textBaselineDescriptor.get ? function() {
            return textBaselineDescriptor.get.call(this);
        } : undefined,
        configurable: true,
        enumerable: true
    });
}

const canvas = new fabric.Canvas('c', {
    width: window.innerWidth - 100,
    height: window.innerHeight - 150,
    backgroundColor: 'transparent',
    subTargetCheck: true
});

let currentArrowStyle = 'solid';
let currentArrowThickness = 2;
let currentColor = '#4a90e2';
let currentFillColor = '#ffffff';
let pendingStrokeApply = false;
let pendingFillApply = false;
let isDragging = false;
let lastPosX = 0;
let lastPosY = 0;
let historyStack = [];
let historyIndex = -1;
let isRestoringHistory = false;
let clipboard = null;

// Initialize currentColor from color-picker
document.addEventListener('DOMContentLoaded', function() {
    const colorPicker = document.getElementById('color-picker');
    if (colorPicker) {
        currentColor = colorPicker.value;
    }
    const fillColorPicker = document.getElementById('fill-color-picker');
    if (fillColorPicker) {
        currentFillColor = fillColorPicker.value;
    }
});

// Кастомный класс для умных стрелок
fabric.Arrow = fabric.util.createClass(fabric.Line, {
    type: 'arrow',
    initialize: function(x1, y1, x2, y2, options) {
        options || (options = {});
        this.callSuper('initialize', [x1, y1, x2, y2], options);
        this.set('id', options.id || generateId());
        this.set('linkFrom', options.linkFrom || null);
        this.set('linkTo', options.linkTo || null);
        this.setControlsVisibility({
            tl: false, tr: false, bl: false, br: false,
            ml: false, mt: false, mr: false, mb: false
        });
    },
    _render: function(ctx) {
        const x1 = this.x1, y1 = this.y1, x2 = this.x2, y2 = this.y2;
        const angle = Math.atan2(y2 - y1, x2 - x1);
        const headLength = 15;
        const headWidth = 10;
        
        ctx.save();
        ctx.beginPath();
        ctx.moveTo(x1, y1);
        ctx.lineTo(x2, y2);
        ctx.strokeStyle = this.stroke;
        ctx.lineWidth = this.strokeWidth;
        ctx.lineCap = this.strokeLineCap || 'round';
        ctx.stroke();

        ctx.translate(x2, y2);
        ctx.rotate(angle);
        ctx.beginPath();
        ctx.moveTo(0, 0);
        ctx.lineTo(-headLength, -headWidth / 2);
        ctx.lineTo(-headLength, headWidth / 2);
        ctx.closePath();
        ctx.fillStyle = this.stroke;
        ctx.fill();
        ctx.restore();
    }
});

fabric.Arrow.fromObject = function(object, callback) {
    return fabric.Object._fromObject('Arrow', object, callback);
};

// Кастомные контролы для стрелок
const arrowControls = {
    p1: new fabric.Control({
        positionHandler: function(dim, finalMatrix, fabricObject) {
            const x = fabricObject.x1 - fabricObject.left;
            const y = fabricObject.y1 - fabricObject.top;
            return fabric.util.transformPoint({ x, y }, finalMatrix);
        },
        actionHandler: function(eventData, transform, x, y) {
            const target = transform.target;
            const localPoint = fabric.util.transformPoint({ x, y }, fabric.util.invertTransform(transform.target.calcTransformMatrix()));
            target.set({ x1: localPoint.x + target.left, y1: localPoint.y + target.top });
            snapArrowEnd(target, 'from');
            return true;
        },
        cursorStyle: 'crosshair'
    }),
    p2: new fabric.Control({
        positionHandler: function(dim, finalMatrix, fabricObject) {
            const x = fabricObject.x2 - fabricObject.left;
            const y = fabricObject.y2 - fabricObject.top;
            return fabric.util.transformPoint({ x, y }, finalMatrix);
        },
        actionHandler: function(eventData, transform, x, y) {
            const target = transform.target;
            const localPoint = fabric.util.transformPoint({ x, y }, fabric.util.invertTransform(transform.target.calcTransformMatrix()));
            target.set({ x2: localPoint.x + target.left, y2: localPoint.y + target.top });
            snapArrowEnd(target, 'to');
            return true;
        },
        cursorStyle: 'crosshair'
    })
};

fabric.Arrow.prototype.controls = arrowControls;

// Генерация уникального ID для объектов
function generateId() {
    return 'obj_' + Date.now() + '_' + Math.random().toString(36).substr(2, 9);
}

// История undo/redo
function getCanvasSnapshot() {
    return JSON.stringify(canvas.toJSON(['id', 'linkFrom', 'linkTo', 'flowNodeType', 'linkedShapeId', 'linkedTextId', 'noteType']));
}

function updateHistoryButtons() {
    const undoBtn = document.getElementById('undo-btn');
    const redoBtn = document.getElementById('redo-btn');
    if (!undoBtn || !redoBtn) return;
    undoBtn.disabled = historyIndex <= 0;
    redoBtn.disabled = historyIndex >= historyStack.length - 1;
}

function pushHistory() {
    if (isRestoringHistory) return;
    const snapshot = getCanvasSnapshot();
    if (historyStack[historyIndex] === snapshot) return;
    if (historyIndex < historyStack.length - 1) {
        historyStack = historyStack.slice(0, historyIndex + 1);
    }
    historyStack.push(snapshot);
    historyIndex = historyStack.length - 1;
    updateHistoryButtons();
}

function loadHistoryState(index) {
    if (index < 0 || index >= historyStack.length) return;
    const state = historyStack[index];
    isRestoringHistory = true;
    canvas.loadFromJSON(state, () => {
        canvas.renderAll();
        isRestoringHistory = false;
        historyIndex = index;
        updateHistoryButtons();
    }, function(o, object) {
        if (object.type === 'arrow') {
            object.set('id', o.id);
            object.set('linkFrom', o.linkFrom);
            object.set('linkTo', o.linkTo);
        }
    });
}

function undoAction() {
    if (historyIndex > 0) {
        loadHistoryState(historyIndex - 1);
    }
}

function redoAction() {
    if (historyIndex < historyStack.length - 1) {
        loadHistoryState(historyIndex + 1);
    }
}

// Загрузка
if (window.initialData) {
    isRestoringHistory = true;
    canvas.loadFromJSON(window.initialData, () => {
        canvas.setBackgroundColor('transparent', () => canvas.renderAll());
        canvas.renderAll();
        isRestoringHistory = false;
        pushHistory();
    }, function(o, object) {
        // Восстановление кастомных свойств для стрелок
        if (object.type === 'arrow') {
            object.set('id', o.id);
            object.set('linkFrom', o.linkFrom);
            object.set('linkTo', o.linkTo);
        }
    });
}

// РЕЖИМЫ
let isDrawingArrow = false;
let arrowStart = null;
let tempArrow = null;

function setMode(mode) {
    document.querySelectorAll('.tool-btn').forEach(b => b.classList.remove('active'));
    canvas.isDrawingMode = (mode === 'draw');
    canvas.mode = mode;
    if (mode === 'draw') {
        document.getElementById('t-draw').classList.add('active');
        canvas.freeDrawingBrush.color = document.getElementById('color-picker').value;
        canvas.freeDrawingBrush.width = 3;
    } else if (mode === 'select') {
        document.getElementById('t-select').classList.add('active');
    }
    // Сброс режима стрелок
    isDrawingArrow = false;
    arrowStart = null;
    if (tempArrow) {
        canvas.remove(tempArrow);
        tempArrow = null;
    }
}

// ОБВОДКА И СВОЙСТВА
function applyColor(val) {
    currentColor = val;
    const obj = canvas.getActiveObject();
    pendingStrokeApply = !obj;
    pendingFillApply = false;

    if (canvas.isDrawingMode) {
        canvas.freeDrawingBrush.color = val;
    }
    
    if (obj) {
        applyStrokeToObject(obj, val);
        canvas.renderAll();
        pushHistory();
    }
}

function applyFillColor(val) {
    currentFillColor = val;
    const obj = canvas.getActiveObject();
    pendingFillApply = !obj;

    if (!obj) return;

    applyFillToObject(obj, val);
    canvas.renderAll();
    pushHistory();
}

function applyStrokeToObject(obj, val) {
    if (!obj) return;

    if (obj.noteType === 'note') {
        obj.set('stroke', val);
        return;
    }

    if ((obj.type === 'i-text' || obj.type === 'textbox') && obj.linkedShapeId) {
        const linkedShape = canvas.getObjects().find(o => o.id === obj.linkedShapeId);
        if (linkedShape && linkedShape.noteType === 'note') {
            linkedShape.set('stroke', val);
        } else {
            obj.set('fill', val);
        }
        return;
    }

    if (obj.type === 'i-text' || obj.type === 'textbox') {
        obj.set('fill', val);
    } else if (obj.type === 'group') {
        obj.forEachObject(item => {
            item.set('stroke', val);
            if (item.type === 'triangle') item.set('fill', val);
        });
    } else {
        obj.set('stroke', val);
    }
}

function applyFillToObject(obj, val) {
    if (!obj || isArrowGroup(obj)) return;

    if ((obj.type === 'i-text' || obj.type === 'textbox') && obj.linkedShapeId) {
        const linkedShape = canvas.getObjects().find(o => o.id === obj.linkedShapeId);
        if (linkedShape) {
            linkedShape.set('fill', val);
            return;
        }
    }

    if (obj.noteType === 'note') {
        obj.set('fill', val);
        return;
    }

    if (obj.type === 'group') {
        obj.forEachObject(item => {
            if (item.type !== 'line' && item.type !== 'triangle' && item.type !== 'textbox') {
                item.set('fill', val);
            }
        });
    } else if (obj.type !== 'i-text' && obj.type !== 'textbox') {
        obj.set('fill', val);
    }
}

function isArrowGroup(obj) {
    if (!obj || obj.type !== 'group') return false;
    const hasLine = obj.getObjects().some(item => item.type === 'line');
    const hasTriangle = obj.getObjects().some(item => item.type === 'triangle');
    return hasLine && hasTriangle;
}

function isFillableObject(obj) {
    if (!obj) return false;
    if (isArrowGroup(obj)) return false;
    if ((obj.type === 'i-text' || obj.type === 'textbox') && obj.linkedShapeId) {
        const linkedShape = canvas.getObjects().find(o => o.id === obj.linkedShapeId);
        return linkedShape && linkedShape.noteType === 'note';
    }
    if (obj.type === 'group') {
        return obj.getObjects().some(item => item.type !== 'line' && item.type !== 'textbox');
    }
    return obj.fill !== undefined && obj.type !== 'arrow';
}

function getObjectFillValue(obj) {
    if (!obj) return currentFillColor;
    if ((obj.type === 'i-text' || obj.type === 'textbox') && obj.linkedShapeId) {
        const linkedShape = canvas.getObjects().find(o => o.id === obj.linkedShapeId);
        if (linkedShape && linkedShape.noteType === 'note' && typeof linkedShape.fill === 'string') {
            return linkedShape.fill;
        }
    }
    if (obj.type === 'group') {
        const fillObj = obj.getObjects().find(item => item.type !== 'line' && item.type !== 'textbox');
        if (fillObj && typeof fillObj.fill === 'string' && fillObj.fill !== 'transparent') {
            return fillObj.fill;
        }
    }
    if (typeof obj.fill === 'string' && obj.fill !== 'transparent') {
        return obj.fill;
    }
    return currentFillColor;
}

function updateFillControlVisibility(obj) {
    const fillControl = document.getElementById('fill-color-control');
    const fillPicker = document.getElementById('fill-color-picker');
    if (!fillControl || !fillPicker) return;
    if (isFillableObject(obj)) {
        fillControl.style.display = '';
        fillPicker.value = getObjectFillValue(obj);
    } else {
        fillControl.style.display = 'none';
    }
}

function applyFontFamily(value) {
    const obj = canvas.getActiveObject();
    if (obj && (obj.type === 'i-text' || obj.type === 'textbox')) {
        obj.set('fontFamily', value);
        canvas.renderAll();
        pushHistory();
    }
}

function applyFontSize(val) {
    const obj = canvas.getActiveObject();
    const size = parseInt(val, 10);
    if (obj && (obj.type === 'i-text' || obj.type === 'textbox') && !isNaN(size)) {
        obj.set('fontSize', size);
        canvas.renderAll();
        pushHistory();
    }
}

function getSelectedTextStyleValue(obj, styleName) {
    if (typeof obj.getSelectionStyles === 'function' && typeof obj.selectionStart === 'number' && typeof obj.selectionEnd === 'number' && obj.selectionEnd > obj.selectionStart) {
        const styles = obj.getSelectionStyles(obj.selectionStart, obj.selectionEnd);
        if (styles && styles.length > 0) {
            const firstValue = styles[0][styleName];
            const allSame = styles.every(style => style[styleName] === firstValue);
            return allSame ? firstValue : null;
        }
    }
    return obj[styleName];
}

function setSelectedTextStyle(obj, styleName, styleValue) {
    if (typeof obj.setSelectionStyles === 'function' && typeof obj.selectionStart === 'number' && typeof obj.selectionEnd === 'number' && obj.selectionEnd > obj.selectionStart) {
        obj.setSelectionStyles({ [styleName]: styleValue }, obj.selectionStart, obj.selectionEnd);
    } else {
        obj.set(styleName, styleValue);
    }
}

function toggleBold() {
    const obj = canvas.getActiveObject();
    if (obj && (obj.type === 'i-text' || obj.type === 'textbox')) {
        const currentWeight = getSelectedTextStyleValue(obj, 'fontWeight') || 'normal';
        const newWeight = currentWeight === 'bold' ? 'normal' : 'bold';
        setSelectedTextStyle(obj, 'fontWeight', newWeight);
        updateFormatButtons();
        canvas.renderAll();
        pushHistory();
    }
}

function toggleItalic() {
    const obj = canvas.getActiveObject();
    if (obj && (obj.type === 'i-text' || obj.type === 'textbox')) {
        const currentStyle = getSelectedTextStyleValue(obj, 'fontStyle') || 'normal';
        const newStyle = currentStyle === 'italic' ? 'normal' : 'italic';
        setSelectedTextStyle(obj, 'fontStyle', newStyle);
        updateFormatButtons();
        canvas.renderAll();
        pushHistory();
    }
}

function toggleUnderline() {
    const obj = canvas.getActiveObject();
    if (obj && (obj.type === 'i-text' || obj.type === 'textbox')) {
        const currentDecoration = getSelectedTextStyleValue(obj, 'underline');
        const isUnderlined = currentDecoration === true;
        setSelectedTextStyle(obj, 'underline', !isUnderlined);
        updateFormatButtons();
        canvas.renderAll();
        pushHistory();
    }
}

function updateFormatButtons() {
    const obj = canvas.getActiveObject();
    if (obj && (obj.type === 'i-text' || obj.type === 'textbox')) {
        const boldBtn = document.getElementById('bold-btn');
        const italicBtn = document.getElementById('italic-btn');
        const underlineBtn = document.getElementById('underline-btn');

        const isBold = getSelectedTextStyleValue(obj, 'fontWeight') === 'bold';
        const isItalic = getSelectedTextStyleValue(obj, 'fontStyle') === 'italic';
        const isUnderline = getSelectedTextStyleValue(obj, 'underline') === true;

        if (boldBtn) boldBtn.classList.toggle('active', isBold);
        if (italicBtn) italicBtn.classList.toggle('active', isItalic);
        if (underlineBtn) underlineBtn.classList.toggle('active', isUnderline);
    }
}

function applyArrowThickness(val) {
    currentArrowThickness = parseInt(val, 10);
    const obj = canvas.getActiveObject();
    if (obj && obj.type === 'group') {
        // Assuming it's an arrow group, update strokeWidth for all line objects
        obj.forEachObject(item => {
            if (item.type === 'line') {
                item.set('strokeWidth', currentArrowThickness);
            }
        });
        canvas.renderAll();
        pushHistory();
    }
}

function resizeFontSizeInput(input) {
    if (!input) return;
    input.style.width = 'auto';
    const width = Math.max(90, input.scrollWidth + 4);
    input.style.width = width + 'px';
}

function getArrowStartPosition() {
    const active = canvas.getActiveObject();
    let base;
    if (active && active.type !== 'arrow') {
        base = active.getCenterPoint();
    } else {
        base = canvas.getCenter();
    }
    const x = (base.left !== undefined ? base.left : base.x) + 80;
    const y = (base.top !== undefined ? base.top : base.y) + 80;
    return { x, y };
}

function setCurrentArrowStyle(style) {
    currentArrowStyle = style;
    const start = getArrowStartPosition();
    const fromX = start.x;
    const fromY = start.y;
    const toX = start.x + 160;
    const toY = start.y;
    createArrowLine(style, fromX, fromY, toX, toY);
    document.querySelectorAll('.tool-btn').forEach(b => b.classList.remove('active'));
    document.getElementById('t-select').classList.add('active');
    canvas.isDrawingMode = false;
    canvas.mode = 'select';
}

function addArrowObject(style) {
    const start = getArrowStartPosition();
    const fromX = start.x;
    const fromY = start.y;
    const toX = start.x + 160;
    const toY = start.y;
    createArrowLine(style, fromX, fromY, toX, toY);
}

function applyStrokeWidth(val) {
    const obj = canvas.getActiveObject();
    if (!obj) {
        return;
    }
    if (obj.type !== 'i-text' && obj.type !== 'textbox') {
        obj.set('strokeWidth', parseInt(val, 10));
        canvas.renderAll();
        pushHistory();
    }
    if (canvas.isDrawingMode) canvas.freeDrawingBrush.width = parseInt(val, 10);
}

// ДОБАВЛЕНИЕ ОБЪЕКТОВ
function addText() {
    const t = new fabric.Textbox('', {
        left: 120,
        top: 120,
        width: 260,
        height: 120,
        fontSize: 20,
        fill: currentColor,
        textAlign: 'left',
        padding: 10,
        editable: true,
        fontFamily: 'Arial',
        borderColor: '#cbd5e1',
        cornerColor: '#94a3b8'
    });
    canvas.add(t);
    canvas.setActiveObject(t);
    setMode('select');
}

function addNote() {
    const x = 200, y = 200;
    const noteSize = 200;
    const textPadding = 20;
    
    // 1. Создаем КРАСИВЫЙ фон
    const bg = new fabric.Rect({
        left: x, top: y,
        width: noteSize, height: noteSize,
        fill: currentColor || '#fef08a',
        stroke: 'rgba(0,0,0,0.05)',
        strokeWidth: 1,
        rx: 4, ry: 4,
        originX: 'center', originY: 'center',
        noteType: 'note',
        shadow: new fabric.Shadow({
            color: 'rgba(0,0,0,0.15)',
            blur: 15,
            offsetX: 4,
            offsetY: 6
        })
    });
    const bgId = generateId();
    bg.set('id', bgId);

    // 2. Создаем текст
    const text = new fabric.Textbox('Заметка', {
        left: x, top: y,
        width: noteSize - textPadding * 2,
        fontSize: 20,
        fill: '#1e293b',
        textAlign: 'center',
        fontFamily: 'Arial',
        originX: 'center', originY: 'center',
        editable: true,
        splitByGrapheme: true,
        lockScalingX: true,
        lockScalingY: true,
        lockRotation: true
    });
    const textId = generateId();
    text.set('id', textId);

    // 3. Связываем
    bg.linkedTextId = textId;
    text.linkedShapeId = bgId;

    canvas.add(bg);
    canvas.add(text);
    canvas.setActiveObject(text);
    text.enterEditing();
    text.selectAll();
    setMode('select');
}

function addFrame() {
    const frame = new fabric.Rect({
        left: 180,
        top: 180,
        width: 260,
        height: 180,
        fill: 'rgba(255,255,255,0.06)',
        stroke: '#4a90e2',
        strokeDashArray: [8, 5],
        strokeWidth: 2,
        selectable: true,
        hasControls: true,
        hoverCursor: 'move'
    });
    canvas.add(frame);
    canvas.setActiveObject(frame);
    updateFillControlVisibility(frame);
    setMode('select');
}

function addShape(type) {
    let obj;
    const common = { left: 200, top: 200, fill: 'transparent', stroke: currentColor, strokeWidth: 3 };
    if (type === 'rect') obj = new fabric.Rect({ ...common, width: 100, height: 100 });
    else if (type === 'circle') obj = new fabric.Circle({ ...common, radius: 50 });
    else if (type === 'ellipse') obj = new fabric.Ellipse({ ...common, rx: 60, ry: 40, originX: 'center', originY: 'center' });
    else if (type === 'triangle') obj = new fabric.Triangle({ ...common, width: 110, height: 100 });
    else if (type === 'diamond') obj = new fabric.Polygon([ { x: 0, y: 50 }, { x: 50, y: 0 }, { x: 100, y: 50 }, { x: 50, y: 100 } ], { ...common, left: 180, top: 180, originX: 'center', originY: 'center' });
    else if (type === 'rounded') obj = new fabric.Rect({ ...common, width: 120, height: 80, rx: 18, ry: 18 });
    else if (type === 'hexagon') obj = new fabric.Polygon([
        { x: 50, y: 0 }, { x: 93.3, y: 25 }, { x: 93.3, y: 75 }, { x: 50, y: 100 }, { x: 6.7, y: 75 }, { x: 6.7, y: 25 }
    ], { ...common, left: 180, top: 180, originX: 'center', originY: 'center' });
    else if (type === 'star') obj = new fabric.Polygon([
        { x: 50, y: 0 }, { x: 61, y: 35 }, { x: 98, y: 35 }, { x: 68, y: 57 }, { x: 79, y: 91 }, { x: 50, y: 70 }, { x: 21, y: 91 }, { x: 32, y: 57 }, { x: 2, y: 35 }, { x: 39, y: 35 }
    ], { ...common, left: 180, top: 180, originX: 'center', originY: 'center' });
    else if (type === 'pentagon') obj = new fabric.Polygon([
        { x: 50, y: 0 }, { x: 95.1, y: 30.9 }, { x: 77.6, y: 90.5 }, { x: 22.4, y: 90.5 }, { x: 4.9, y: 30.9 }
    ], { ...common, left: 180, top: 180, originX: 'center', originY: 'center' });
    else if (type === 'trapezoid') obj = new fabric.Polygon([
        { x: 20, y: 0 }, { x: 80, y: 0 }, { x: 100, y: 100 }, { x: 0, y: 100 }
    ], { ...common, left: 180, top: 180, originX: 'center', originY: 'center' });
    if (obj) {
        canvas.add(obj);
        canvas.setActiveObject(obj);
        updateFillControlVisibility(obj);
        setMode('select');
    }
}

// ДОБАВЛЕНИЕ УЗЛОВ БЛОК-СХЕМ
function addFlowNode(type) {
    let shape;
    const common = { left: 200, top: 200, fill: 'transparent', stroke: currentColor, strokeWidth: 3, originX: 'center', originY: 'center' };
    
    if (type === 'process') {
        shape = new fabric.Rect({ ...common, width: 120, height: 60 });
    } else if (type === 'decision') {
        shape = new fabric.Polygon([
            { x: 0, y: 30 }, { x: 60, y: 0 }, { x: 120, y: 30 }, { x: 60, y: 60 }
        ], { ...common, left: 200, top: 200 });
    } else if (type === 'terminator') {
        shape = new fabric.Ellipse({ ...common, rx: 70, ry: 30 });
    } else if (type === 'data') {
        shape = new fabric.Polygon([
            { x: 20, y: 0 }, { x: 100, y: 0 }, { x: 120, y: 60 }, { x: 0, y: 60 }
        ], { ...common, left: 200, top: 200 });
    }
    
    if (shape) {
        const shapeId = generateId();
        shape.set('id', shapeId);
        
        const textWidth = shape.width ? shape.width - 20 : 100;
        const textNode = new fabric.Textbox(type === 'process' ? 'Процесс' : type === 'decision' ? 'Условие' : type === 'terminator' ? 'Начало' : 'Данные', {
            left: 200,
            top: 200,
            width: textWidth,
            fontSize: 14,
            fill: '#333',
            textAlign: 'center',
            editable: true,
            fontFamily: 'Arial',
            originX: 'center',
            originY: 'center'
        });
        const textId = generateId();
        textNode.set('id', textId);
        
        // Связывание
        shape.linkedTextId = textId;
        textNode.linkedShapeId = shapeId;
        
        canvas.add(shape);
        canvas.add(textNode);
        canvas.setActiveObject(shape);
        updateFillControlVisibility(shape);
        setMode('select');
        console.log('Добавлен узел блок-схемы:', type, 'shapeId:', shapeId, 'textId:', textId);
    }
}

// СЕТКА И УТИЛИТЫ
function toggleGrid() {
    document.querySelector('.canvas-area').classList.toggle('has-grid');
    document.getElementById('grid-btn').classList.toggle('active');
}

function toggleDropdown(id) {
    document.querySelectorAll('.tool-btn-group').forEach(group => {
        if (group.querySelector('#' + id)) {
            group.classList.toggle('open');
        } else {
            group.classList.remove('open');
        }
    });
}

document.addEventListener('click', function(event) {
    if (!event.target.closest('.tool-btn-group')) {
        document.querySelectorAll('.tool-btn-group.open').forEach(group => group.classList.remove('open'));
    }
});

canvas.on('selection:created', (e) => {
    const obj = e.selected[0];
    const isText = obj.type.includes('text');
    const isArrow = obj.type === 'group' && obj.getObjects().some(item => item.type === 'line');

    const fontControl = document.getElementById('font-control');
    fontControl.style.display = isText ? '' : 'none';

    const textFormatControl = document.getElementById('text-format-control');
    textFormatControl.style.display = isText ? '' : 'none';

    const arrowThicknessControl = document.getElementById('arrow-thickness-control');
    arrowThicknessControl.style.display = isArrow ? '' : 'none';

    if (isText) {
        const familySelect = document.getElementById('font-family');
        const fontSizeInput = document.getElementById('font-size');
        if (familySelect) familySelect.value = obj.fontFamily || 'Arial';
        if (fontSizeInput) {
            fontSizeInput.value = obj.fontSize || 20;
            resizeFontSizeInput(fontSizeInput);
        }
        updateFormatButtons();
    }
    if (isArrow) {
        const thicknessSelect = document.getElementById('arrow-thickness');
        if (thicknessSelect) thicknessSelect.value = currentArrowThickness;
    }

    if (pendingStrokeApply) {
        applyStrokeToObject(obj, currentColor);
        pendingStrokeApply = false;
    }
    if (pendingFillApply && isFillableObject(obj)) {
        applyFillToObject(obj, currentFillColor);
        pendingFillApply = false;
    }

    updateFillControlVisibility(obj);
    document.getElementById('delete-btn').style.display = 'inline-block';
});
canvas.on('selection:updated', (e) => {
    const obj = e.selected[0];
    const isText = obj.type.includes('text');
    const isArrow = obj.type === 'group' && obj.getObjects().some(item => item.type === 'line');

    const fontControl = document.getElementById('font-control');
    fontControl.style.display = isText ? '' : 'none';

    const textFormatControl = document.getElementById('text-format-control');
    textFormatControl.style.display = isText ? '' : 'none';

    const arrowThicknessControl = document.getElementById('arrow-thickness-control');
    arrowThicknessControl.style.display = isArrow ? '' : 'none';

    if (isText) {
        const familySelect = document.getElementById('font-family');
        const fontSizeInput = document.getElementById('font-size');
        if (familySelect) familySelect.value = obj.fontFamily || 'Arial';
        if (fontSizeInput) {
            fontSizeInput.value = obj.fontSize || 20;
            resizeFontSizeInput(fontSizeInput);
        }
        updateFormatButtons();
    }
    if (isArrow) {
        const thicknessSelect = document.getElementById('arrow-thickness');
        if (thicknessSelect) thicknessSelect.value = currentArrowThickness;
    }

    if (pendingStrokeApply) {
        applyStrokeToObject(obj, currentColor);
        pendingStrokeApply = false;
    }
    if (pendingFillApply && isFillableObject(obj)) {
        applyFillToObject(obj, currentFillColor);
        pendingFillApply = false;
    }

    updateFillControlVisibility(obj);
});
canvas.on('selection:cleared', () => {
    document.getElementById('font-control').style.display = 'none';
    document.getElementById('text-format-control').style.display = 'none';
    document.getElementById('arrow-thickness-control').style.display = 'none';
    document.getElementById('delete-btn').style.display = 'none';
    updateFillControlVisibility(null);
});

// ОБРАБОТЧИКИ ДЛЯ РИСОВАНИЯ СТРЕЛОК
canvas.on('mouse:down', function(e) {
    if (canvas.mode === 'arrow') {
        const pointer = canvas.getPointer(e.e);
        arrowStart = pointer;
        isDrawingArrow = true;
        
        // Найти объект под курсором для linkFrom
        const target = canvas.findTarget(e.e);
        const linkFromId = target && target.id ? target.id : null;
        
        tempArrow = new fabric.Arrow(pointer.x, pointer.y, pointer.x, pointer.y, {
            stroke: '#4a90e2',
            strokeWidth: 3,
            linkFrom: linkFromId,
            selectable: false
        });
        canvas.add(tempArrow);
        console.log('Начато рисование стрелки от:', pointer, 'linkFrom:', linkFromId);
    }
});

canvas.on('mouse:move', function(e) {
    if (isDrawingArrow && tempArrow) {
        const pointer = canvas.getPointer(e.e);
        tempArrow.set({ x2: pointer.x, y2: pointer.y });
        canvas.renderAll();
    }
});

canvas.on('mouse:up', function(e) {
    if (isDrawingArrow && tempArrow) {
        const pointer = canvas.getPointer(e.e);
        tempArrow.set({ x2: pointer.x, y2: pointer.y });
        
        // Snapping для конца
        snapArrowEnd(tempArrow, 'to');
        
        tempArrow.set('selectable', true);
        canvas.setActiveObject(tempArrow);
        setMode('select');
        
        console.log('Завершено рисование стрелки:', tempArrow);
        isDrawingArrow = false;
        arrowStart = null;
        tempArrow = null;
    }
});

// ФУНКЦИЯ SNAPPING ДЛЯ СТРЕЛОК
function snapArrowEnd(arrow, end) {
    const objects = canvas.getObjects();
    const endPoint = end === 'from' ? { x: arrow.x1, y: arrow.y1 } : { x: arrow.x2, y: arrow.y2 };
    
    for (const obj of objects) {
        if (obj === arrow || !obj.id) continue;
        const bounds = obj.getBoundingRect(true, true);
        if (endPoint.x >= bounds.left && endPoint.x <= bounds.left + bounds.width &&
            endPoint.y >= bounds.top && endPoint.y <= bounds.top + bounds.height) {
            // Приоритет: shape, а не textNode
            const targetId = obj.linkedShapeId ? obj.linkedShapeId : obj.id;
            const center = obj.getCenterPoint();
            if (end === 'from') {
                arrow.set({ x1: center.x, y1: center.y, linkFrom: targetId });
            } else {
                arrow.set({ x2: center.x, y2: center.y, linkTo: targetId });
            }
            arrow.setCoords();
            console.log('Snapped arrow', end, 'to object:', targetId);
            break;
        }
    }
}

// СЛЕДОВАНИЕ СТРЕЛОК ЗА ОБЪЕКТАМИ
canvas.on('object:moving', function(e) {
    const movedObj = e.target;
    if (!movedObj.id) return;
    
    // Обновление связанных объектов (shape и textNode)
    if (movedObj.linkedTextId) {
        const linkedText = canvas.getObjects().find(obj => obj.id === movedObj.linkedTextId);
        if (linkedText) {
            linkedText.set({ left: movedObj.left, top: movedObj.top });
            linkedText.setCoords();
        }
    } else if (movedObj.linkedShapeId) {
        const linkedShape = canvas.getObjects().find(obj => obj.id === movedObj.linkedShapeId);
        if (linkedShape) {
            linkedShape.set({ left: movedObj.left, top: movedObj.top });
            linkedShape.setCoords();
        }
    }
    
    // Обновление стрелок
    const arrows = canvas.getObjects().filter(obj => obj.type === 'arrow');
    arrows.forEach(arrow => {
        let updated = false;
        if (arrow.linkFrom === movedObj.id) {
            const center = movedObj.getCenterPoint();
            arrow.set({ x1: center.x, y1: center.y });
            updated = true;
        }
        if (arrow.linkTo === movedObj.id) {
            const center = movedObj.getCenterPoint();
            arrow.set({ x2: center.x, y2: center.y });
            updated = true;
        }
        if (updated) {
            arrow.setCoords();
            console.log('Updated arrow position for moved object:', movedObj.id);
        }
    });
});

// АВТО-РЕСАЙЗ ФИГУР ПРИ ИЗМЕНЕНИИ ТЕКСТА
canvas.on('text:changed', function(e) {
    const textNode = e.target;
    updateFormatButtons(); // Обновляем состояние кнопок форматирования при изменении текста
    if (!textNode.linkedShapeId) return;
    
    const linkedShape = canvas.getObjects().find(obj => obj.id === textNode.linkedShapeId);
    if (!linkedShape) return;
    
    const textWidth = textNode.width;
    const textHeight = textNode.height;
    const padding = 20;
    
    if (linkedShape.noteType === 'note') {
        // Для заметки оставляем размер фиксированным и центрируем текст внутри блока.
        textNode.set({ left: linkedShape.left, top: linkedShape.top });
        textNode.setCoords();
    } else {
        let newWidth = Math.max(textWidth + padding, linkedShape.width || 120);
        let newHeight = Math.max(textHeight + padding, linkedShape.height || 60);
        
        if (linkedShape.type === 'rect') {
            linkedShape.set({ width: newWidth, height: newHeight });
        } else if (linkedShape.type === 'ellipse') {
            linkedShape.set({ rx: newWidth / 2, ry: newHeight / 2 });
        } else if (linkedShape.type === 'polygon') {
            const scaleX = newWidth / (linkedShape.width || 120);
            const scaleY = newHeight / (linkedShape.height || 60);
            linkedShape.set({ scaleX, scaleY });
        }
    }
    
    linkedShape.setCoords();
    canvas.renderAll();
    console.log('Auto-resized shape for text change:', textNode.id);
});

// ОБРАБОТЧИК ДВОЙНОГО КЛИКА ДЛЯ РЕДАКТИРОВАНИЯ ТЕКСТА В СТИКЕРАХ
canvas.on('mouse:dblclick', function(e) {
    const target = e.target;
    if (target && target.type === 'group' && target.noteType === 'note') {
        const rect = target.item(0);
        const textObj = target.item(1);
        if (textObj && textObj.type === 'textbox') {
            // Оставляем фон на месте и редактируем отдельный текстовый объект
            canvas.remove(target);
            rect.set({
                left: target.left,
                top: target.top,
                originX: 'center',
                originY: 'center',
                selectable: false,
                evented: false
            });
            textObj.set({
                left: target.left,
                top: target.top,
                originX: 'center',
                originY: 'center',
                editable: true,
                width: 130
            });
            canvas.add(rect);
            canvas.add(textObj);
            canvas.setActiveObject(textObj);
            textObj.enterEditing();
            textObj.selectAll();
            canvas.renderAll();

            const onExit = function() {
                textObj.off('editing:exited', onExit);
                canvas.remove(textObj);
                canvas.remove(rect);
                const newGroup = new fabric.Group([rect, textObj], {
                    left: target.left,
                    top: target.top,
                    originX: 'center',
                    originY: 'center',
                    noteType: 'note',
                    lockUniScaling: true,
                    lockAspectRatio: true,
                    lockScalingFlip: true,
                    hasControls: true
                });
                canvas.add(newGroup);
                canvas.setActiveObject(newGroup);
                canvas.renderAll();
            };
            textObj.on('editing:exited', onExit);
        }
    }
});

// ОБРАБОТЧИК ДВОЙНОГО КЛИКА ДЛЯ РЕДАКТИРОВАНИЯ ТЕКСТА В ГРУППАХ
canvas.on('mouse:dblclick', function(e) {
    const target = e.target;
    if (target && target.type === 'group' && target.flowNodeType) {
        // Распаковываем группу
        const items = target.getObjects();
        const shape = items.find(item => item.type !== 'textbox');
        const textObj = items.find(item => item.type === 'textbox');
        
        if (textObj) {
            // Временно убираем группу, добавляем текст для редактирования
            canvas.remove(target);
            textObj.set({
                left: target.left,
                top: target.top,
                editable: true
            });
            canvas.add(textObj);
            canvas.setActiveObject(textObj);
            textObj.enterEditing();
            textObj.selectAll();
            
            // После выхода из редактирования пересобираем группу
            textObj.on('editing:exited', function() {
                canvas.remove(textObj);
                
                // Пересчитываем размеры фигуры под новый текст
                const textWidth = textObj.width || 100;
                const textHeight = textObj.height || 20;
                
                if (shape.type === 'rect') {
                    shape.set({ width: Math.max(120, textWidth + 20), height: Math.max(60, textHeight + 20) });
                } else if (shape.type === 'ellipse') {
                    shape.set({ rx: Math.max(70, textWidth / 2 + 10), ry: Math.max(30, textHeight / 2 + 10) });
                } else if (shape.type === 'polygon') {
                    // Для ромба и параллелограмма масштабируем
                    const scaleX = Math.max(1, (textWidth + 20) / 120);
                    const scaleY = Math.max(1, (textHeight + 20) / 60);
                    shape.set({ scaleX, scaleY });
                }
                
                // Создаём новую группу
                const newGroup = new fabric.Group([shape, textObj], {
                    left: target.left,
                    top: target.top,
                    id: target.id,
                    flowNodeType: target.flowNodeType
                });
                
                canvas.add(newGroup);
                canvas.setActiveObject(newGroup);
                canvas.renderAll();
                
                // Убираем обработчик, чтобы не дублировался
                textObj.off('editing:exited');
            });
        }
    }
});

canvas.on('mouse:down', (e) => {
    if (e.e.altKey && e.e.button === 0) {
        isDragging = true;
        lastPosX = e.e.clientX;
        lastPosY = e.e.clientY;
        canvas.setCursor('grab');
        canvas.defaultCursor = 'grab';
        canvas.selection = false;
        canvas.discardActiveObject();
        canvas.renderAll();
        e.e.preventDefault();
    }
});

canvas.on('mouse:move', (e) => {
    if (isDragging) {
        const pointer = new fabric.Point(e.e.clientX - lastPosX, e.e.clientY - lastPosY);
        canvas.relativePan(pointer);
        lastPosX = e.e.clientX;
        lastPosY = e.e.clientY;
        e.e.preventDefault();
    }
});

canvas.on('mouse:up', (e) => {
    if (isDragging) {
        isDragging = false;
        canvas.setCursor('default');
        canvas.defaultCursor = 'default';
        canvas.selection = true;
        canvas.renderAll();
        e.e.preventDefault();
    }
});

canvas.on('mouse:wheel', (e) => {
    const deltaY = e.e.deltaY;
    const zoom = canvas.getZoom() * Math.pow(0.999, deltaY);
    const newZoom = Math.min(10, Math.max(0.1, zoom));
    const pointer = canvas.getPointer(e.e);
    canvas.zoomToPoint(new fabric.Point(pointer.x, pointer.y), newZoom);
    e.e.preventDefault();
});

canvas.on('object:added', () => pushHistory());
canvas.on('object:modified', () => pushHistory());
canvas.on('object:removed', () => pushHistory());
canvas.on('path:created', () => pushHistory());
canvas.on('text:changed', () => pushHistory());

document.addEventListener('keydown', (e) => {
    const target = e.target;
    if (target && (target.tagName === 'INPUT' || target.tagName === 'TEXTAREA' || target.isContentEditable)) {
        return;
    }

    const isMac = navigator.platform.toUpperCase().indexOf('MAC') >= 0;
    const cmdKey = isMac ? e.metaKey : e.ctrlKey;
    if (!cmdKey) return;

    const key = e.code;
    if (key === 'KeyZ' && !e.shiftKey) {
        e.preventDefault();
        undoAction();
    }
    if (key === 'KeyY' || (key === 'KeyZ' && e.shiftKey)) {
        e.preventDefault();
        redoAction();
    }
    if (key === 'KeyC') {
        e.preventDefault();
        const activeObjects = canvas.getActiveObjects();
        if (activeObjects.length > 0) {
            Promise.all(activeObjects.map(obj => new Promise(resolve => obj.clone(resolve)))).then(clones => {
                clipboard = clones;
            });
        }
    }
});

document.addEventListener('paste', (e) => {
    const target = e.target;
    if (target && (target.tagName === 'INPUT' || target.tagName === 'TEXTAREA' || target.isContentEditable)) {
        return;
    }

    const items = e.clipboardData ? e.clipboardData.items : [];
    let imageInserted = false;

    for (let i = 0; i < items.length; i++) {
        if (items[i].type.indexOf('image') !== -1) {
            e.preventDefault();
            const blob = items[i].getAsFile();
            const reader = new FileReader();
            reader.onload = function(evt) {
                fabric.Image.fromURL(evt.target.result, (img) => {
                    img.set({ left: 100, top: 100 });
                    canvas.add(img);
                    canvas.setActiveObject(img);
                    setMode('select');
                    canvas.renderAll();
                    pushHistory();
                });
            };
            reader.readAsDataURL(blob);
            imageInserted = true;
            break; // Вставляем только первое изображение
        }
    }

    if (!imageInserted && clipboard && clipboard.length > 0) {
        e.preventDefault();
        clipboard.forEach(clone => {
            clone.clone(c => {
                c.set({ left: c.left + 10, top: c.top + 10 });
                canvas.add(c);
            });
        });
        canvas.renderAll();
        pushHistory();
    }
});

function deleteSelected() {
    const activeObjects = canvas.getActiveObjects();
    activeObjects.forEach(obj => canvas.remove(obj));
    canvas.discardActiveObject();
    canvas.renderAll();
}

const currentMapId = window.currentMapId || null;

function saveDashboard() {
    const json = JSON.stringify(canvas.toJSON(['id', 'linkFrom', 'linkTo', 'flowNodeType', 'src']));
    showSaveModal(json);
}

function showSaveModal(contentJson) {
    const titleInput = document.getElementById('map-title');
    const categorySelect = document.getElementById('map-category');
    const descriptionInput = document.getElementById('map-description');
    const coverKeepRadio = document.getElementById('cover-keep');
    const coverKeepLabel = document.getElementById('cover-keep-label');

    titleInput.value = window.currentMapData?.title || '';
    categorySelect.value = window.currentMapData?.category || '';
    descriptionInput.value = window.currentMapData?.description || '';

    if (window.currentMapId) {
        coverKeepLabel.style.display = '';
        coverKeepRadio.checked = true;
    } else {
        coverKeepLabel.style.display = 'none';
        document.getElementById('cover-screenshot').checked = true;
    }

    document.getElementById('save-modal').style.display = 'flex';
    document.getElementById('save-form').onsubmit = function(e) {
        e.preventDefault();
        const title = titleInput.value.trim();
        const category = categorySelect.value.trim();
        const description = descriptionInput.value.trim();

        if (!window.currentMapId && !title) {
            return alert('Введите название карты');
        }

        const coverOption = document.querySelector('input[name="coverOption"]:checked').value;
        if (coverOption === 'screenshot') {
            const prevBg = canvas.backgroundColor;
            canvas.setBackgroundColor('white', () => {
                canvas.renderAll();
                const thumbnail = canvas.toDataURL('image/png');
                canvas.setBackgroundColor(prevBg, () => canvas.renderAll());
                sendSaveRequest(title, category, description, contentJson, thumbnail);
            });
            return;
        }

        if (coverOption === 'keep') {
            sendSaveRequest(title, category, description, contentJson, '');
            return;
        }

        const thumbnail = generateDefaultCover();
        sendSaveRequest(title, category, description, contentJson, thumbnail);
    };
}

function sendSaveRequest(title, category, description, contentJson, thumbnail) {
    const body = new URLSearchParams({
        title,
        category,
        description,
        content: contentJson,
        thumbnail
    });
    if (currentMapId) {
        body.append('map_id', currentMapId);
    }

    if (typeof showPageLoader === 'function') {
        showPageLoader('Сохраняем карту...');
    }

    fetch('save_map.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: body.toString()
    }).then(r => r.json()).then(d => {
        if (d.status === 'success') {
            closeModal();
            document.getElementById('save-form').reset();
            if (!currentMapId) {
                canvas.clear();
                canvas.discardActiveObject();
                canvas.renderAll();
                alert('Карта создана и очищен дашборд.');
            } else {
                alert('Карта обновлена.');
            }
        } else {
            alert('Ошибка: ' + d.message);
        }
    }).catch(e => alert('Ошибка сети')).finally(() => {
        if (typeof hidePageLoader === 'function') {
            hidePageLoader();
        }
    });
}

function generateDefaultCover() {
    const w = 600;
    const h = 360;
    const tempCanvas = document.createElement('canvas');
    tempCanvas.width = w;
    tempCanvas.height = h;
    const ctx = tempCanvas.getContext('2d');
    const grad = ctx.createLinearGradient(0, 0, w, h);
    grad.addColorStop(0, '#86d3d4');
    grad.addColorStop(1, '#ffffff');
    ctx.fillStyle = grad;
    ctx.fillRect(0, 0, w, h);
    ctx.fillStyle = 'rgba(15, 23, 42, 0.12)';
    ctx.fillRect(0, 0, w, h);
    ctx.fillStyle = '#fff';
    ctx.font = 'bold 32px Arial';
    ctx.fillText('MindFlow', 30, 220);
    ctx.font = '16px Arial';
    ctx.fillText('Ментальная карта', 30, 260);
    return tempCanvas.toDataURL('image/png');
}

function closeModal() {
    document.getElementById('save-modal').style.display = 'none';
}

function openTemplatesModal() {
    document.getElementById('templates-modal').style.display = 'flex';
}

function closeTemplatesModal() {
    document.getElementById('templates-modal').style.display = 'none';
}

// ЗАГРУЗКА ШАБЛОНОВ
function loadTemplate(type) {
    if (!confirm('Загрузить шаблон? Текущий холст будет очищен.')) return;
    
    canvas.clear();
    console.log('Загружаем шаблон:', type);
    
    if (type === 'swot') {
        // SWOT: 2x2 таблица
        const labels = ['Strengths', 'Weaknesses', 'Opportunities', 'Threats'];
        const positions = [
            { x: 150, y: 150 }, { x: 350, y: 150 },
            { x: 150, y: 350 }, { x: 350, y: 350 }
        ];
        
        labels.forEach((label, i) => {
            const rect = new fabric.Rect({
                left: positions[i].x, top: positions[i].y, width: 150, height: 150,
                fill: 'transparent', stroke: '#4a90e2', strokeWidth: 2, originX: 'center', originY: 'center'
            });
            const rectId = generateId();
            rect.set('id', rectId);
            
            const textNode = new fabric.Textbox(label, {
                left: positions[i].x, top: positions[i].y, width: 130, fontSize: 16, fill: '#333',
                textAlign: 'center', editable: true, fontFamily: 'Arial', originX: 'center', originY: 'center'
            });
            const textId = generateId();
            textNode.set('id', textId);
            
            rect.linkedTextId = textId;
            textNode.linkedShapeId = rectId;
            
            canvas.add(rect);
            canvas.add(textNode);
        });
        
    } else if (type === 'mindmap') {
        // Центральный овал + 3 ответвления
        const center = canvas.getCenter();
        const centralNode = addFlowNodeAt('terminator', center.left, center.top, 'Главная идея');
        
        const branches = [
            { x: center.left - 200, y: center.top - 100, text: 'Ветвь 1' },
            { x: center.left + 200, y: center.top - 100, text: 'Ветвь 2' },
            { x: center.left, y: center.top + 150, text: 'Ветвь 3' }
        ];
        
        branches.forEach(branch => {
            const node = addFlowNodeAt('process', branch.x, branch.y, branch.text);
            // Создаём стрелку от центра к ветви
            const arrow = new fabric.Arrow(center.left, center.top, branch.x, branch.y, {
                stroke: '#4a90e2', strokeWidth: 3, linkFrom: centralNode.id, linkTo: node.id
            });
            canvas.add(arrow);
        });
        
    } else if (type === 'flowchart') {
        // Вертикальная цепочка: Овал -> Прямоугольник -> Ромб
        const startY = 150;
        const stepY = 150;
        
        const startNode = addFlowNodeAt('terminator', canvas.getCenter().left, startY, 'Начало');
        const processNode = addFlowNodeAt('process', canvas.getCenter().left, startY + stepY, 'Действие');
        const decisionNode = addFlowNodeAt('decision', canvas.getCenter().left, startY + 2 * stepY, 'Условие?');
        
        // Стрелки
        const arrow1 = new fabric.Arrow(canvas.getCenter().left, startY + 30, canvas.getCenter().left, startY + stepY - 30, {
            stroke: '#4a90e2', strokeWidth: 3, linkFrom: startNode.id, linkTo: processNode.id
        });
        const arrow2 = new fabric.Arrow(canvas.getCenter().left, startY + stepY + 30, canvas.getCenter().left, startY + 2 * stepY - 30, {
            stroke: '#4a90e2', strokeWidth: 3, linkFrom: processNode.id, linkTo: decisionNode.id
        });
        canvas.add(arrow1);
        canvas.add(arrow2);
    }
    
    canvas.renderAll();
}

// Вспомогательная функция для добавления узла в шаблоне
function addFlowNodeAt(type, x, y, textContent) {
    let shape;
    const common = { left: x, top: y, fill: 'transparent', stroke: '#4a90e2', strokeWidth: 3, originX: 'center', originY: 'center' };
    
    if (type === 'process') {
        shape = new fabric.Rect({ ...common, width: 120, height: 60 });
    } else if (type === 'decision') {
        shape = new fabric.Polygon([
            { x: 0, y: 30 }, { x: 60, y: 0 }, { x: 120, y: 30 }, { x: 60, y: 60 }
        ], { ...common });
    } else if (type === 'terminator') {
        shape = new fabric.Ellipse({ ...common, rx: 70, ry: 30 });
    }
    
    const shapeId = generateId();
    shape.set('id', shapeId);
    
    const textWidth = shape.width ? shape.width - 20 : 100;
    const textNode = new fabric.Textbox(textContent, {
        left: x, top: y, width: textWidth, fontSize: 14, fill: '#333', textAlign: 'center',
        editable: true, fontFamily: 'Arial', originX: 'center', originY: 'center'
    });
    const textId = generateId();
    textNode.set('id', textId);
    
    shape.linkedTextId = textId;
    textNode.linkedShapeId = shapeId;
    
    canvas.add(shape);
    canvas.add(textNode);
    return shape;
}

function uploadImage(input) {
    const file = input.files[0];
    if (file) {
        const reader = new FileReader();
        reader.onload = (e) => {
            fabric.Image.fromURL(e.target.result, (img) => {
                img.set({ left: 100, top: 100 });
                canvas.add(img);
                canvas.setActiveObject(img);
                setMode('select');
            });
        };
        reader.readAsDataURL(file);
    }
}

function clearCanvas() { if(confirm('Очистить всё?')) canvas.clear(); }

function createArrowLine(style, fromX, fromY, toX, toY) {
    const length = Math.hypot(toX - fromX, toY - fromY);
    const angle = Math.atan2(toY - fromY, toX - fromX) * 180 / Math.PI;
    const lineOptions = {
        strokeWidth: currentArrowThickness,
        stroke: currentColor,
        fill: currentColor,
        originX: 'left',
        originY: 'center'
    };
    const head = new fabric.Triangle({ width: 15, height: 15, fill: currentColor, originX: 'center', originY: 'center' });
    let groupItems = [];

    if (style === 'solid' || style === 'dashed' || style === 'line' || style === 'dashed-line') {
        const line = new fabric.Line([0, 0, length, 0], {
            ...lineOptions,
            strokeDashArray: (style === 'dashed' || style === 'dashed-line') ? [7, 5] : null
        });
        groupItems.push(line);
        if (style === 'solid' || style === 'dashed') {
            head.set({ left: length, top: 0, angle: 90 });
            groupItems.push(head);
        }
    } else if (style === 'double') {
        const line1 = new fabric.Line([0, -2, length, -2], lineOptions);
        const line2 = new fabric.Line([0, 2, length, 2], lineOptions);
        head.set({ left: length, top: 0, angle: 90 });
        groupItems = [line1, line2, head];
    }

    if (groupItems.length > 0) {
        const group = new fabric.Group(groupItems, {
            left: fromX,
            top: fromY,
            originX: 'center',
            originY: 'center',
            angle: angle,
            selectable: true
        });
        canvas.add(group);
        canvas.setActiveObject(group);
        setMode('select');
    }
}

function getAttachmentPoint(obj, corner) {
    const rect = obj.getBoundingRect(true, true);
    const points = {
        tl: { x: rect.left, y: rect.top },
        tr: { x: rect.left + rect.width, y: rect.top },
        bl: { x: rect.left, y: rect.top + rect.height },
        br: { x: rect.left + rect.width, y: rect.top + rect.height },
        mt: { x: rect.left + rect.width / 2, y: rect.top },
        mb: { x: rect.left + rect.width / 2, y: rect.top + rect.height },
        ml: { x: rect.left, y: rect.top + rect.height / 2 },
        mr: { x: rect.left + rect.width, y: rect.top + rect.height / 2 },
    };
    return points[corner] || points.mt;
}

function getArrowTargetPoint(fromPoint, corner) {
    const offset = 140;
    const map = {
        tl: { x: fromPoint.x - offset, y: fromPoint.y - offset },
        tr: { x: fromPoint.x + offset, y: fromPoint.y - offset },
        bl: { x: fromPoint.x - offset, y: fromPoint.y + offset },
        br: { x: fromPoint.x + offset, y: fromPoint.y + offset },
        mt: { x: fromPoint.x, y: fromPoint.y - offset },
        mb: { x: fromPoint.x, y: fromPoint.y + offset },
        ml: { x: fromPoint.x - offset, y: fromPoint.y },
        mr: { x: fromPoint.x + offset, y: fromPoint.y },
    };
    return map[corner] || map.mt;
}

function addArrowFromControl(target, controlName) {
    const point = getAttachmentPoint(target, controlName);
    const end = getArrowTargetPoint(point, controlName);
    createArrowLine(currentArrowStyle, point.x, point.y, end.x, end.y);
}
function downloadPNG() { const a = document.createElement('a'); a.download='flow.png'; a.href=canvas.toDataURL(); a.click(); }
function downloadPDF() {
    const pdf = new jspdf.jsPDF('l', 'px', [canvas.width, canvas.height]);
    pdf.addImage(canvas.toDataURL('image/jpeg', 1.0), 'JPEG', 0, 0); pdf.save("flow.pdf");
}

// Удаление элементов с помощью клавиши Delete
window.addEventListener('keydown', function(e) {
    if (e.key === 'Delete') {
        const activeObjects = canvas.getActiveObjects();
        if (activeObjects.length > 0) {
            activeObjects.forEach(obj => canvas.remove(obj));
            canvas.discardActiveObject();
            canvas.renderAll();
            e.preventDefault();
        }
    }
});