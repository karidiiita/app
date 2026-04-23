(() => {
  const app = document.getElementById('testsApp');
  if (!app) return;

  const tests = JSON.parse(app.dataset.tests || '[]');

  const el = (id) => document.getElementById(id);

  const testsSections = el('testsSections');
  const testSearch = el('testSearch');
  const testsChips = el('testsChips');

  const kpiOverdue = el('kpiOverdue');
  const kpiToday = el('kpiToday');

  const stageWelcome = el('stageWelcome');
  const stageIntro = el('stageIntro');
  const stageQuiz = el('stageQuiz');
  const stageResult = el('stageResult');

  const introTopic = el('introTopic');
  const introTitle = el('introTitle');
  const introDue = el('introDue');
  const introDueBadge = el('introDueBadge');
  const introQuestions = el('introQuestions');
  const introTime = el('introTime');
  const introLast = el('introLast');
  const introBack = el('introBack');
  const introStart = el('introStart');

  const quizTopic = el('quizTopic');
  const quizTitle = el('quizTitle');
  const quizDue = el('quizDue');
  const quizTimer = el('quizTimer');
  const quizProgressFill = el('quizProgressFill');
  const quizProgressText = el('quizProgressText');
  const quizQuestion = el('quizQuestion');
  const quizAnswers = el('quizAnswers');
  const quizTextWrap = el('quizTextWrap');
  const quizTextInput = el('quizTextInput');
  const quizNav = el('quizNav');

  const quizPrev = el('quizPrev');
  const quizSkip = el('quizSkip');
  const quizCheck = el('quizCheck');
  const quizNext = el('quizNext');

  const resultScore = el('resultScore');
  const resultTime = el('resultTime');
  const resultNext = el('resultNext');
  const resultBackToList = el('resultBackToList');
  const resultRepeat = el('resultRepeat');

  const STORAGE_KEY = 'mindflow.tests.results.v1';

  let currentTest = null;
  let index = 0;
  let answers = [];
  let checkedQuestions = []; // Массив для отслеживания проверенных вопросов
  let timerTick = null;
  let seconds = 0;

  let activeFilter = 'all';

  function showStage(which) {
    stageWelcome.hidden = which !== 'welcome';
    stageIntro.hidden = which !== 'intro';
    stageQuiz.hidden = which !== 'quiz';
    stageResult.hidden = which !== 'result';
  }

  function formatTime(sec) {
    const m = Math.floor(sec / 60);
    const s = sec % 60;
    return `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
  }

  function startTimer() {
    stopTimer();
    seconds = 0;
    quizTimer.textContent = `⏱ ${formatTime(seconds)}`;
    timerTick = setInterval(() => {
      seconds += 1;
      quizTimer.textContent = `⏱ ${formatTime(seconds)}`;
    }, 1000);
  }

  function stopTimer() {
    if (timerTick) clearInterval(timerTick);
    timerTick = null;
  }

  function parseDate(iso) {
    const t = Date.parse(String(iso || ''));
    return Number.isFinite(t) ? t : 0;
  }

  function isSameDay(a, b) {
    return a.getFullYear() === b.getFullYear() && a.getMonth() === b.getMonth() && a.getDate() === b.getDate();
  }

  function formatDue(ts) {
    const d = new Date(ts);
    const now = new Date();

    const hhmm = d.toLocaleTimeString('ru-RU', { hour: '2-digit', minute: '2-digit' });

    if (isSameDay(d, now)) return `Сегодня ${hhmm}`;
    const tomorrow = new Date(now);
    tomorrow.setDate(now.getDate() + 1);
    if (isSameDay(d, tomorrow)) return `Завтра ${hhmm}`;

    return d.toLocaleString('ru-RU', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' });
  }

  function getStatusLabel(test) {
    const cls = classify(test);
    if (cls.overdue) return 'Просрочено';
    if (cls.today) return 'Сегодня';
    if (cls.upcoming) return 'Предстоящее';
    return '—';
  }

  function loadResults() {
    try {
      const raw = localStorage.getItem(STORAGE_KEY);
      const arr = raw ? JSON.parse(raw) : [];
      return Array.isArray(arr) ? arr : [];
    } catch {
      return [];
    }
  }

  function getLastResult(testId) {
    const serverTest = tests.find(t => t.id === testId);
    if (serverTest?.lastResult) {
      return serverTest.lastResult;
    }

    const arr = loadResults().filter(r => r.testId === testId);
    if (!arr.length) return null;
    arr.sort((a, b) => parseDate(b.finishedAt) - parseDate(a.finishedAt));
    return arr[0];
  }

  function effectiveDueAt(test) {
    // если уже есть результат — используем nextRepeatAt как план
    const last = getLastResult(test.id);
    if (last?.nextRepeatAt) return parseDate(last.nextRepeatAt);
    if (test.nextRepeatAt) return parseDate(test.nextRepeatAt);
    return parseDate(test.dueAt);
  }

  function classify(test) {
    const due = effectiveDueAt(test);
    const now = Date.now();

    const overdue = due > 0 && due < now;
    const today = due > 0 && isSameDay(new Date(due), new Date());
    const upcoming = due >= now && !today;

    return { due, overdue, today, upcoming };
  }

  function renderSidebar() {
    const q = (testSearch.value || '').trim().toLowerCase();
    const now = Date.now();

    const items = tests
      .map(t => {
        const cls = classify(t);
        const text = `${t.topic} ${t.title}`.toLowerCase();
        const matches = !q || text.includes(q);
        return { t, ...cls, matches };
      })
      .filter(x => x.matches);

    // KPI
    const overdueCount = items.filter(x => x.overdue).length;
    const todayCount = items.filter(x => x.today && !x.overdue).length;
    kpiOverdue.textContent = String(overdueCount);
    kpiToday.textContent = String(todayCount);

    // применяем фильтр чипов
    const filtered = items.filter(x => {
      if (activeFilter === 'overdue') return x.overdue;
      if (activeFilter === 'today') return x.today && !x.overdue;
      if (activeFilter === 'upcoming') return x.upcoming && !x.overdue;
      return true;
    });

    // секции
    const sections = [
      { key: 'overdue', title: 'Просроченные', predicate: x => x.overdue },
      { key: 'today', title: 'Сегодня', predicate: x => x.today && !x.overdue },
      { key: 'upcoming', title: 'Предстоящие', predicate: x => x.upcoming && !x.overdue },
    ];

    testsSections.innerHTML = '';

    sections.forEach(sec => {
      const secItems = filtered.filter(sec.predicate).sort((a, b) => a.due - b.due);
      if (!secItems.length) return;

      const wrap = document.createElement('div');
      wrap.className = 'tests-section';

      const head = document.createElement('div');
      head.className = 'tests-section-head';
      head.innerHTML = `<div class="tests-section-title">${sec.title}</div><div class="tests-section-count">${secItems.length}</div>`;

      const list = document.createElement('div');
      list.className = 'tests-list';

      secItems.forEach(({ t, due, overdue }) => {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'test-item';
        btn.dataset.testId = t.id;

        if (currentTest?.id === t.id) btn.classList.add('is-active');
        if (overdue) btn.classList.add('is-overdue');
        const statusLabel = getStatusLabel(t);
        btn.classList.toggle('is-today', !overdue && statusLabel === 'Сегодня');
        btn.classList.toggle('is-upcoming', !overdue && statusLabel === 'Предстоящее');
        const last = getLastResult(t.id);
        const lastStr = last
          ? `${last.score.correct}/${last.score.total}`
          : '—';

        btn.innerHTML = `
          <div class="test-item-top">
            <div>
              <div class="test-topic">${t.topic}</div>
            </div>
            <div class="test-due">${formatDue(due)}</div>
          </div>
          <div class="test-title">${t.title}</div>
          <div class="test-meta">
            <span>${t.questions.length} вопросов</span>
            <span>≈ ${t.timeLimitMin} мин</span>
            <span>рез: ${lastStr}</span>
          </div>
        `;

        list.appendChild(btn);
      });

      wrap.appendChild(head);
      wrap.appendChild(list);
      testsSections.appendChild(wrap);
    });

    // если вообще пусто
    if (!testsSections.children.length) {
      const empty = document.createElement('div');
      empty.className = 'tests-empty';
      empty.textContent = 'Тесты не найдены по текущим условиям.';
      testsSections.appendChild(empty);
    }
  }

  function openIntro(testId) {
    const test = tests.find(t => t.id === testId);
    if (!test) return;

    currentTest = test;
    index = 0;
    answers = new Array(test.questions.length).fill(null);
    checkedQuestions = new Array(test.questions.length).fill(false);

    introTopic.textContent = test.topic;
    introTitle.textContent = test.title;

    const cls = classify(test);
    introDue.textContent = formatDue(cls.due);
    const statusLabel = getStatusLabel(test);
    introDueBadge.textContent = statusLabel;
    introDueBadge.hidden = statusLabel === '—';

    introQuestions.textContent = String(test.questions.length);
    introTime.textContent = String(test.timeLimitMin);

    const last = getLastResult(test.id);
    introLast.textContent = last ? `${last.score.correct}/${last.score.total}` : '—';

    renderSidebar();
    showStage('intro');
  }

  function renderNavDots() {
    quizNav.innerHTML = '';
    for (let i = 0; i < currentTest.questions.length; i++) {
      const dot = document.createElement('button');
      dot.type = 'button';
      dot.className = 'nav-dot';
      if (i === index) dot.classList.add('is-current');

      const a = answers[i];
      const answered = (a !== null) && (typeof a !== 'string' || a.trim() !== '') && (!Array.isArray(a) || a.length > 0);
      dot.classList.add(answered ? 'is-answered' : 'is-empty');

      dot.title = `Вопрос ${i + 1}`;
      dot.addEventListener('click', () => {
        index = i;
        renderQuestion();
      });

      quizNav.appendChild(dot);
    }
  }

  function renderQuestion() {
    const q = currentTest.questions[index];

    quizTopic.textContent = currentTest.topic;
    quizTitle.textContent = currentTest.title;

    const cls = classify(currentTest);
    quizDue.textContent = cls.overdue
      ? `Просрочено: нужно было ${formatDue(cls.due)}`
      : `Время прохождения: ${formatDue(cls.due)}`;

    quizProgressText.textContent = `${index + 1} / ${currentTest.questions.length}`;
    quizProgressFill.style.width = `${Math.round(((index + 1) / currentTest.questions.length) * 100)}%`;

    quizQuestion.textContent = q.q;

    quizAnswers.innerHTML = '';
    quizTextWrap.hidden = true;

    const saved = answers[index];
    const hasAnswer = (saved !== null && saved !== undefined && saved !== '' &&
                      (typeof saved !== 'string' || saved.trim() !== '') &&
                      (!Array.isArray(saved) || saved.length > 0));

    // Показывать правильные ответы только если вопрос уже был проверен
    const showFeedback = hasAnswer && (checkedQuestions[index] || false);

    if (q.type === 'single') {
      q.options.forEach((opt, i) => {
        const label = document.createElement('label');
        label.className = 'answer-option';
        const input = document.createElement('input');
        input.type = 'radio';
        input.name = 'q';
        input.value = String(i);
        input.checked = saved === i;
        const span = document.createElement('span');
        span.textContent = opt;

        // Показывать правильный ответ зеленым только после проверки
        if (showFeedback && i === q.answer) {
          label.classList.add('is-correct');
        }
        // Подсвечивать неправильный выбор красным только после проверки
        if (showFeedback && saved === i && i !== q.answer) {
          label.classList.add('is-wrong');
        }

        input.addEventListener('change', () => {
          answers[index] = i;
          // Не показывать сразу правильный ответ, только сохранить выбор
          renderNavDots();
        });

        label.appendChild(input);
        label.appendChild(span);
        quizAnswers.appendChild(label);
      });
    } else if (q.type === 'multi') {
      const set = new Set(Array.isArray(saved) ? saved : []);
      const correctSet = Array.isArray(q.answer) ? new Set(q.answer) : new Set();

      q.options.forEach((opt, i) => {
        const label = document.createElement('label');
        label.className = 'answer-option';
        const input = document.createElement('input');
        input.type = 'checkbox';
        input.value = String(i);
        input.checked = set.has(i);
        const span = document.createElement('span');
        span.textContent = opt;

        // Показывать правильные ответы зеленым только после проверки
        if (showFeedback && correctSet.has(i)) {
          label.classList.add('is-correct');
        }
        // Подсвечивать неправильные выборы красным только после проверки
        if (showFeedback && set.has(i) && !correctSet.has(i)) {
          label.classList.add('is-wrong');
        }

        input.addEventListener('change', () => {
          const s = new Set(Array.isArray(answers[index]) ? answers[index] : []);
          if (input.checked) s.add(i);
          else s.delete(i);
          answers[index] = [...s].sort((a, b) => a - b);
          // Не показывать сразу правильный ответ, только сохранить выбор
          renderNavDots();
        });

        label.appendChild(input);
        label.appendChild(span);
        quizAnswers.appendChild(label);
      });
    } else if (q.type === 'text') {
      quizTextWrap.hidden = false;
      quizTextInput.value = typeof saved === 'string' ? saved : '';
      quizTextInput.oninput = () => {
        answers[index] = quizTextInput.value;
        // Не показывать сразу правильный ответ, только сохранить выбор
        renderNavDots();
      };

      // Показывать подсветку только после проверки
      if (showFeedback) {
        const userAnswer = String(saved ?? '').trim().toLowerCase();
        const correctAnswer = String(q.answerText ?? '').trim().toLowerCase();
        const isCorrect = userAnswer !== '' && userAnswer === correctAnswer;
        const isWrong = userAnswer !== '' && userAnswer !== correctAnswer;

        quizTextInput.classList.toggle('is-correct', isCorrect);
        quizTextInput.classList.toggle('is-wrong', isWrong);

        const hint = quizTextWrap.querySelector('.quiz-hint');
        if (isCorrect) {
          hint.textContent = '✓ Правильно!';
        } else if (isWrong) {
          hint.textContent = `Правильный ответ: ${String(q.answerText ?? '').trim()}`;
        } else {
          hint.textContent = 'Подсказка: регистр не важен';
        }
      } else {
        // Если не проверено, убрать подсветку и показать обычную подсказку
        quizTextInput.classList.remove('is-correct', 'is-wrong');
        const hint = quizTextWrap.querySelector('.quiz-hint');
        hint.textContent = 'Подсказка: регистр не важен';
      }
    }

    quizPrev.disabled = index === 0;
    quizNext.textContent = index === currentTest.questions.length - 1 ? 'Завершить' : 'Далее';
    
    // Управление видимостью кнопки "Проверить"
    const isChecked = checkedQuestions[index] || false;
    quizCheck.hidden = !hasAnswer || isChecked;
    
    renderNavDots();
  }

  function evaluate() {
    let correct = 0;

    currentTest.questions.forEach((q, i) => {
      const a = answers[i];

      if (q.type === 'single') {
        if (typeof a === 'number' && a === q.answer) correct++;
      }

      if (q.type === 'multi') {
        const aa = Array.isArray(a) ? a : [];
        const bb = Array.isArray(q.answer) ? q.answer : [];
        if (aa.length === bb.length && aa.every((v, idx) => v === bb[idx])) correct++;
      }

      if (q.type === 'text') {
        const user = String(a ?? '').trim().toLowerCase();
        const right = String(q.answerText ?? '').trim().toLowerCase();
        if (user !== '' && user === right) correct++;
      }
    });

    return { correct, total: currentTest.questions.length };
  }

  function nextIntervalByDifficulty(diff) {
    if (diff === 'hard') return { label: '1 день', ms: 1 * 24 * 60 * 60 * 1000 };
    if (diff === 'easy') return { label: '7 дней', ms: 7 * 24 * 60 * 60 * 1000 };
    return { label: '3 дня', ms: 3 * 24 * 60 * 60 * 1000 };
  }

  function saveLocalResult(payload) {
    const raw = localStorage.getItem(STORAGE_KEY);
    const arr = raw ? JSON.parse(raw) : [];
    arr.push(payload);
    localStorage.setItem(STORAGE_KEY, JSON.stringify(arr));
  }

  async function saveResultToServer(payload) {
    try {
      const response = await fetch('reviews.php?action=save_review_result', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload),
      });

      if (!response.ok) {
        return null;
      }

      const result = await response.json();
      if (result?.status !== 'ok') {
        return null;
      }

      return result;
    } catch (error) {
      console.error('Не удалось сохранить результат на сервере', error);
      return null;
    }
  }

  async function saveResult(diff) {
    const { correct, total } = evaluate();
    const interval = nextIntervalByDifficulty(diff);
    const nextAt = Date.now() + interval.ms;

    const payload = {
      testId: currentTest.id,
      topic: currentTest.topic,
      title: currentTest.title,
      finishedAt: new Date().toISOString(),
      durationSec: seconds,
      score: { correct, total },
      difficulty: diff,
      nextRepeatAt: new Date(nextAt).toISOString(),
    };

    saveLocalResult(payload);

    const serverResult = await saveResultToServer(payload);
    if (serverResult?.lastResult) {
      const matchingTest = tests.find(t => t.id === currentTest.id);
      if (matchingTest) {
        matchingTest.lastResult = serverResult.lastResult;
        matchingTest.nextRepeatAt = serverResult.nextRepeatAt || payload.nextRepeatAt;
      }
      currentTest.lastResult = serverResult.lastResult;
      currentTest.nextRepeatAt = serverResult.nextRepeatAt || payload.nextRepeatAt;
    } else {
      currentTest.lastResult = payload;
      currentTest.nextRepeatAt = payload.nextRepeatAt;
      const matchingTest = tests.find(t => t.id === currentTest.id);
      if (matchingTest) {
        matchingTest.lastResult = payload;
        matchingTest.nextRepeatAt = payload.nextRepeatAt;
      }
    }

    return { intervalLabel: interval.label, nextDate: new Date(payload.nextRepeatAt) };
  }

  function openResult() {
    stopTimer();

    const { correct, total } = evaluate();
    resultScore.textContent = `${correct} / ${total}`;
    resultTime.textContent = formatTime(seconds);

    resultNext.textContent = '—';
    [...stageResult.querySelectorAll('.rating-btn')].forEach(b => b.classList.remove('is-selected'));

    showStage('result');
  }

  // --- Events ---
  testsSections.addEventListener('click', (e) => {
    const btn = e.target.closest('.test-item');
    if (!btn) return;
    openIntro(btn.dataset.testId);
  });

  testSearch.addEventListener('input', () => renderSidebar());

  testsChips.addEventListener('click', (e) => {
    const chip = e.target.closest('.chip');
    if (!chip) return;
    activeFilter = chip.dataset.filter;

    [...testsChips.querySelectorAll('.chip')].forEach(c => c.classList.remove('is-active'));
    chip.classList.add('is-active');

    renderSidebar();
  });

  introBack.addEventListener('click', () => {
    currentTest = null;
    renderSidebar();
    showStage('welcome');
  });

  introStart.addEventListener('click', () => {
    showStage('quiz');
    startTimer();
    renderQuestion();
  });

  quizPrev.addEventListener('click', () => {
    if (index > 0) {
      index -= 1;
      renderQuestion();
    }
  });

  quizSkip.addEventListener('click', () => {
    if (index < currentTest.questions.length - 1) {
      index += 1;
      renderQuestion();
    } else {
      openResult();
    }
  });

  quizCheck.addEventListener('click', () => {
    checkedQuestions[index] = true;
    renderQuestion();
  });

  quizNext.addEventListener('click', () => {
    if (index < currentTest.questions.length - 1) {
      index += 1;
      renderQuestion();
    } else {
      openResult();
    }
  });

  stageResult.addEventListener('click', async (e) => {
    const btn = e.target.closest('.rating-btn');
    if (!btn) return;

    const diff = btn.dataset.diff;
    const { intervalLabel, nextDate } = await saveResult(diff);
    const dt = nextDate.toLocaleString('ru-RU', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' });
    resultNext.textContent = `${intervalLabel} (до ${dt})`;

    [...stageResult.querySelectorAll('.rating-btn')].forEach(b => b.classList.remove('is-selected'));
    btn.classList.add('is-selected');

    // обновим список (из-за nextRepeatAt)
    renderSidebar();
  });

  resultBackToList.addEventListener('click', () => {
    currentTest = null;
    renderSidebar();
    showStage('welcome');
  });

  resultRepeat.addEventListener('click', () => {
    if (!currentTest) return;
    openIntro(currentTest.id);
  });

  // init
  renderSidebar();
  showStage('welcome');
})();