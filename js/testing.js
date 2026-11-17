(() => {
    const $ = id => document.getElementById(id);
    const rules = $('rulesSection');
    const quiz = $('quizContainer');
    const results = $('resultsContainer');
    let questions = [];
    let selected = [];        // индекс выбранного варианта или null
    let answered = [];        // результат ответа: {selected, correct, correctIndex} или null
    let index = 0;
    let mode = '';
    let deadline = 0;
    let timer = null;
    let pending = false;

    function blockQuizEvent(event) {
        event.preventDefault();
    }

    function blockQuizKeys(event) {
        const key = (event.key || '').toLowerCase();
        if (event.key === 'F12') { event.preventDefault(); return; }
        if ((event.ctrlKey || event.metaKey) && ['c', 'x', 'a', 's', 'p', 'u'].includes(key)) {
            event.preventDefault();
            return;
        }
        if (event.ctrlKey && event.shiftKey && ['i', 'j', 'c'].includes(key)) {
            event.preventDefault();
        }
    }

    // Пока идёт тест — запрещаем выделять и копировать текст вопросов.
    function enableNoSelect() {
        quiz.classList.add('no-select');
        ['copy', 'cut', 'contextmenu', 'dragstart'].forEach(name =>
            document.addEventListener(name, blockQuizEvent, true));
        document.addEventListener('keydown', blockQuizKeys, true);
    }

    function disableNoSelect() {
        quiz.classList.remove('no-select');
        ['copy', 'cut', 'contextmenu', 'dragstart'].forEach(name =>
            document.removeEventListener(name, blockQuizEvent, true));
        document.removeEventListener('keydown', blockQuizKeys, true);
    }

    async function api(action, body) {
        const response = await fetch('quiz_api.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/json', 'X-Quiz-Request': '1'},
            credentials: 'same-origin',
            body: JSON.stringify({action, ...body})
        });
        const responseText = await response.text();
        let data;
        try {
            data = responseText ? JSON.parse(responseText) : null;
        } catch (error) {
            throw new Error(`Сервер вернул некорректный ответ (HTTP ${response.status}). Проверьте журнал ошибок PHP.`);
        }
        if (!data) {
            throw new Error(`Сервер не вернул ответ (HTTP ${response.status}). Проверьте версию и журнал ошибок PHP.`);
        }
        if (!response.ok) throw new Error(data.message || 'Ошибка сервера');
        return data;
    }

    function render() {
        const question = questions[index];
        $('currentQuestionNum').textContent = index + 1;
        $('totalQuestions').textContent = questions.length;
        $('questionText').textContent = question.question;
        $('optionsContainer').replaceChildren();

        const answeredState = answered[index];
        question.options.forEach((option, answer) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = option;

            button.className = 'option-btn';
            if (answeredState) {
                // Вопрос уже отвечен: показываем результат, менять ответ нельзя.
                button.disabled = true;
                if (answer === answeredState.selected) {
                    button.classList.add('chosen');
                }
                if (answer === answeredState.correctIndex) {
                    button.classList.add('correct');
                }
                if (answer === answeredState.selected && !answeredState.correct) {
                    button.classList.add('wrong');
                }
            } else {
                button.onclick = () => submitAnswer(index, answer);
            }

            $('optionsContainer').appendChild(button);
        });

        const feedback = $('answerFeedback');
        if (answeredState) {
            feedback.textContent = answeredState.correct
                ? '✓ Верно!'
                : `✗ Неверно. Правильный ответ: ${question.options[answeredState.correctIndex]}`;
            feedback.className = 'answer-feedback ' + (answeredState.correct ? 'ok' : 'bad');
        } else {
            feedback.textContent = '';
            feedback.className = 'answer-feedback';
        }

        $('prevBtn').disabled = index === 0;
        $('nextBtn').textContent = index === questions.length - 1 ? 'Завершить' : 'Далее →';
        $('questionCounter').textContent = `Отвечено: ${answered.filter(a => a !== null).length} из ${questions.length}`;
    }

    async function submitAnswer(questionIndex, answer) {
        if (pending || answered[questionIndex]) return;
        pending = true;
        try {
            const data = await api('answer', {mode, index: questionIndex, answer});
            if (!data.accepted) return;
            answered[questionIndex] = {
                selected: data.selected,
                correct: data.correct,
                correctIndex: data.correctIndex
            };
            selected[questionIndex] = data.selected;
            render();
        } catch (error) {
            $('finishError').textContent = error.message;
        } finally {
            pending = false;
        }
    }

    function updateTimer() {
        const seconds = Math.max(0, Math.ceil((deadline - Date.now()) / 1000));
        $('timerDisplay').textContent = `${String(Math.floor(seconds / 60)).padStart(2, '0')}:${String(seconds % 60).padStart(2, '0')}`;
        $('timerDisplay').classList.toggle('warning', seconds <= 60);
        if (!seconds) finish();
    }

    async function start(chosenMode) {
        if (pending || questions.length) return;
        $('startError').textContent = '';
        pending = true;
        $('officialBtn').disabled = true;
        $('practiceBtn').disabled = true;
        $('confirmStartBtn').disabled = true;
        try {
            const data = await api('start', {mode: chosenMode, password: chosenMode === 'official' ? $('quizPassword').value : ''});
            mode = chosenMode;
            questions = data.questions;
            selected = Array(questions.length).fill(null);
            answered = Array(questions.length).fill(null);
            deadline = Date.now() + data.seconds * 1000;
            rules.style.display = 'none';
            quiz.classList.remove('hidden');
            quiz.style.display = 'block';
            enableNoSelect();
            render();
            updateTimer();
            timer = setInterval(updateTimer, 1000);
        } catch (error) {
            $('startError').textContent = error.message;
            $('quizPassword').value = '';
        } finally {
            pending = false;
            $('officialBtn').disabled = false;
            $('practiceBtn').disabled = false;
            $('confirmStartBtn').disabled = false;
        }
    }

    async function finish() {
        if (pending || !questions.length) return;
        pending = true;
        clearInterval(timer);
        $('finishBtn').disabled = true;
        $('finishError').textContent = '';
        try {
            const data = await api('finish', {mode});
            quiz.style.display = 'none';
            results.classList.remove('hidden');
            results.style.display = 'block';
            disableNoSelect();
            $('scoreDisplay').textContent = `${data.correct}/${data.total}`;
            $('resultMode').textContent = mode === 'practice' ? 'пробного теста' : 'основного теста';
            $('resultName').textContent = `Сотрудник: ${data.name}`;
            $('resultTime').textContent = `Время: ${new Date().toLocaleString()}`;
            $('resultsLink').href = `results.php?mode=${encodeURIComponent(mode)}`;
            questions = [];
        } catch (error) {
            $('finishError').textContent = error.message;
            if (Date.now() < deadline) timer = setInterval(updateTimer, 1000);
        } finally {
            $('finishBtn').disabled = false;
            pending = false;
        }
    }

    $('officialBtn').onclick = () => {
        $('passwordPanel').classList.remove('hidden');
        $('passwordPanel').style.display = 'block';
        $('quizPassword').focus();
    };
    $('confirmStartBtn').onclick = () => start('official');
    $('quizPassword').onkeydown = event => {
        if (event.key === 'Enter') start('official');
    };
    $('practiceBtn').onclick = () => start('practice');
    $('prevBtn').onclick = () => {
        if (index > 0) {index--; render();}
    };
    $('nextBtn').onclick = () => {
        if (answered[index] === null) {
            $('finishError').textContent = 'Ответьте на вопрос или нажмите «Завершить тест».';
            return;
        }
        $('finishError').textContent = '';
        if (index === questions.length - 1) finish();
        else {index++; render();}
    };
    $('finishBtn').onclick = finish;
})();
