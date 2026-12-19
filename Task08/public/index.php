<?php
require __DIR__ . '/db.php';

$page = $_GET['page'] ?? 'students';
$allowed = ['students', 'student-create', 'student-edit', 'student-delete',
            'exams', 'exam-create', 'exam-edit', 'exam-delete'];
if (!in_array($page, $allowed, true)) {
    $page = 'students';
}

$groups = $pdo->query('SELECT id, group_number FROM groups ORDER BY group_number')->fetchAll();

if ($page === 'students') {
    $groupId = filter_input(INPUT_GET, 'group_id', FILTER_VALIDATE_INT) ?: 0;
    $sql = 'SELECT s.*, g.group_number FROM students s
            JOIN groups g ON g.id = s.group_id';
    if ($groupId > 0) {
        $sql .= ' WHERE s.group_id = :group_id';
    }
    $sql .= ' ORDER BY g.group_number, s.last_name, s.first_name';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($groupId > 0 ? ['group_id' => $groupId] : []);
    $students = $stmt->fetchAll();
}

if ($page === 'student-create' || $page === 'student-edit') {
    $student = ['id' => 0, 'last_name' => '', 'first_name' => '', 'middle_name' => '',
                'birth_date' => '', 'gender' => 'М', 'group_id' => ''];
    if ($page === 'student-edit') {
        $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
        $stmt = $pdo->prepare('SELECT * FROM students WHERE id = ?');
        $stmt->execute([$id]);
        $student = $stmt->fetch();
        if (!$student) redirect('index.php');
    }
    $errors = [];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $student = array_merge($student, $_POST);
        if (trim($_POST['last_name'] ?? '') === '' || trim($_POST['first_name'] ?? '') === '') {
            $errors[] = 'Укажите фамилию и имя.';
        }
        if (!in_array($_POST['gender'] ?? '', ['М', 'Ж'], true)) $errors[] = 'Выберите пол.';
        if (!$errors) {
            $values = [trim($_POST['last_name']), trim($_POST['first_name']),
                trim($_POST['middle_name'] ?? ''), $_POST['birth_date'] ?: null,
                $_POST['gender'], (int)$_POST['group_id']];
            if ($page === 'student-create') {
                $stmt = $pdo->prepare('INSERT INTO students(last_name, first_name, middle_name, birth_date, gender, group_id) VALUES(?,?,?,?,?,?)');
                $stmt->execute($values);
            } else {
                $values[] = (int)$_GET['id'];
                $stmt = $pdo->prepare('UPDATE students SET last_name=?, first_name=?, middle_name=?, birth_date=?, gender=?, group_id=? WHERE id=?');
                $stmt->execute($values);
            }
            redirect('index.php');
        }
    }
}

if ($page === 'student-delete') {
    $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    $stmt = $pdo->prepare('SELECT * FROM students WHERE id = ?');
    $stmt->execute([$id]);
    $student = $stmt->fetch();
    if (!$student) redirect('index.php');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $stmt = $pdo->prepare('DELETE FROM students WHERE id = ?');
        $stmt->execute([$id]);
        redirect('index.php');
    }
}

if ($page === 'exams') {
    $studentId = filter_input(INPUT_GET, 'student_id', FILTER_VALIDATE_INT);
    $stmt = $pdo->prepare('SELECT s.*, g.group_number FROM students s JOIN groups g ON g.id=s.group_id WHERE s.id=?');
    $stmt->execute([$studentId]);
    $examStudent = $stmt->fetch();
    if (!$examStudent) redirect('index.php');
    $stmt = $pdo->prepare('SELECT e.*, d.title AS discipline FROM exams e JOIN disciplines d ON d.id=e.discipline_id WHERE e.student_id=? ORDER BY e.exam_date, e.id');
    $stmt->execute([$studentId]);
    $exams = $stmt->fetchAll();
}

if ($page === 'exam-create' || $page === 'exam-edit') {
    $exam = ['id'=>0, 'student_id'=>filter_input(INPUT_GET, 'student_id', FILTER_VALIDATE_INT) ?: '',
             'discipline_id'=>'', 'exam_date'=>date('Y-m-d'), 'study_year'=>1, 'grade'=>5];
    if ($page === 'exam-edit') {
        $stmt = $pdo->prepare('SELECT * FROM exams WHERE id=?');
        $stmt->execute([filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT)]);
        $exam = $stmt->fetch();
        if (!$exam) redirect('index.php');
    }
    $students = $pdo->query('SELECT s.id, s.last_name, s.first_name, s.group_id, g.group_number,
        g.direction_id, d.title AS direction FROM students s
        JOIN groups g ON g.id=s.group_id JOIN directions d ON d.id=g.direction_id
        ORDER BY g.group_number, s.last_name')->fetchAll();
    $disciplineOptions = $pdo->query('SELECT id, title, direction_id, study_year FROM disciplines ORDER BY direction_id, study_year, title')->fetchAll();
    $examGroupId = 0;
    foreach ($students as $studentOption) {
        if ((int)$studentOption['id'] === (int)$exam['student_id']) { $examGroupId = (int)$studentOption['group_id']; break; }
    }
    $errors = [];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $exam = array_merge($exam, $_POST);
        $studentId = (int)($_POST['student_id'] ?? 0);
        $disciplineId = (int)($_POST['discipline_id'] ?? 0);
        $studyYear = (int)($_POST['study_year'] ?? 0);
        $stmt = $pdo->prepare('SELECT g.direction_id FROM students s JOIN groups g ON g.id=s.group_id WHERE s.id=?');
        $stmt->execute([$studentId]);
        $directionId = $stmt->fetchColumn();
        if (!$directionId) $errors[] = 'Выберите студента.';
        if ($studyYear < 1 || $studyYear > 6) $errors[] = 'Курс должен быть от 1 до 6.';
        if (!in_array((int)($_POST['grade'] ?? 0), [2,3,4,5], true)) $errors[] = 'Оценка должна быть от 2 до 5.';
        $stmt = $pdo->prepare('SELECT id FROM disciplines WHERE id=? AND direction_id=? AND study_year=?');
        $stmt->execute([$disciplineId, $directionId, $studyYear]);
        if (!$stmt->fetchColumn()) $errors[] = 'Выберите дисциплину, соответствующую направлению студента и курсу.';
        if (!$errors) {
            $values = [$studentId, $disciplineId, $_POST['exam_date'], $studyYear, (int)$_POST['grade']];
            if ($page === 'exam-create') {
                $stmt = $pdo->prepare('INSERT INTO exams(student_id, discipline_id, exam_date, study_year, grade) VALUES(?,?,?,?,?)');
                $stmt->execute($values);
            } else {
                $values[] = (int)$_GET['id'];
                $stmt = $pdo->prepare('UPDATE exams SET student_id=?, discipline_id=?, exam_date=?, study_year=?, grade=? WHERE id=?');
                $stmt->execute($values);
            }
            redirect('index.php?page=exams&student_id=' . $studentId);
        }
    }
}

if ($page === 'exam-delete') {
    $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    $stmt = $pdo->prepare('SELECT e.*, s.id AS sid, s.last_name FROM exams e JOIN students s ON s.id=e.student_id WHERE e.id=?');
    $stmt->execute([$id]);
    $exam = $stmt->fetch();
    if (!$exam) redirect('index.php');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $stmt = $pdo->prepare('DELETE FROM exams WHERE id=?');
        $stmt->execute([$id]);
        redirect('index.php?page=exams&student_id=' . $exam['sid']);
    }
}
?>
<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Учёт студентов и экзаменов</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<header class="top"><div class="wrap"><a href="index.php" class="brand">Учёт студентов</a><span>Лабораторная работа №8</span></div></header>
<main class="wrap">
<?php if ($page === 'students'): ?>
    <div class="heading"><div><h1>Список студентов</h1><p class="muted">Сортировка по группе и фамилии</p></div><a class="button" href="index.php?page=student-create">+ Добавить студента</a></div>
    <form class="filter" method="get" action="index.php">
        <input type="hidden" name="page" value="students">
        <label>Группа
            <select name="group_id">
                <option value="0">Все группы</option>
                <?php foreach ($groups as $group): ?>
                    <option value="<?= h($group['id']) ?>" <?= $groupId == $group['id'] ? 'selected' : '' ?>><?= h($group['group_number']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <button class="button secondary">Показать</button>
    </form>
    <div class="table-wrap"><table><thead><tr><th>Группа</th><th>Фамилия</th><th>Имя</th><th>Отчество</th><th>Пол</th><th>Действия</th></tr></thead><tbody>
    <?php foreach ($students as $s): ?>
        <tr><td><?= h($s['group_number']) ?></td><td><?= h($s['last_name']) ?></td><td><?= h($s['first_name']) ?></td><td><?= h($s['middle_name']) ?></td><td><?= h($s['gender']) ?></td>
        <td class="actions"><a href="index.php?page=student-edit&id=<?= h($s['id']) ?>">Редактировать</a><a href="index.php?page=student-delete&id=<?= h($s['id']) ?>">Удалить</a><a href="index.php?page=exams&student_id=<?= h($s['id']) ?>">Результаты экзаменов</a></td></tr>
    <?php endforeach; ?>
    <?php if (!$students): ?><tr><td colspan="6" class="empty">Студенты не найдены.</td></tr><?php endif; ?>
    </tbody></table></div>
<?php elseif ($page === 'student-create' || $page === 'student-edit'): ?>
    <h1><?= $page === 'student-create' ? 'Добавление студента' : 'Редактирование студента' ?></h1>
    <?php foreach ($errors as $error): ?><p class="error"><?= h($error) ?></p><?php endforeach; ?>
    <form method="post" class="panel">
        <label>Фамилия<input name="last_name" required value="<?= h($student['last_name']) ?>"></label>
        <label>Имя<input name="first_name" required value="<?= h($student['first_name']) ?>"></label>
        <label>Отчество<input name="middle_name" value="<?= h($student['middle_name']) ?>"></label>
        <label>Дата рождения<input type="date" name="birth_date" value="<?= h($student['birth_date']) ?>"></label>
        <label>Группа<select name="group_id" required><option value="">Выберите группу</option>
            <?php foreach ($groups as $group): ?><option value="<?= h($group['id']) ?>" <?= $student['group_id'] == $group['id'] ? 'selected' : '' ?>><?= h($group['group_number']) ?></option><?php endforeach; ?>
        </select></label>
        <fieldset><legend>Пол</legend><label class="inline"><input type="radio" name="gender" value="М" <?= $student['gender'] === 'М' ? 'checked' : '' ?>> Мужской</label><label class="inline"><input type="radio" name="gender" value="Ж" <?= $student['gender'] === 'Ж' ? 'checked' : '' ?>> Женский</label></fieldset>
        <div class="form-actions"><button class="button">Сохранить</button><a class="button secondary" href="index.php">Отмена</a></div>
    </form>
<?php elseif ($page === 'student-delete'): ?>
    <h1>Удаление студента</h1><div class="panel"><p>Удалить студента <strong><?= h($student['last_name'] . ' ' . $student['first_name']) ?></strong>? Его результаты экзаменов также будут удалены.</p><form method="post" class="form-actions"><button class="button danger">Да, удалить</button><a class="button secondary" href="index.php">Отмена</a></form></div>
<?php elseif ($page === 'exams'): ?>
    <div class="heading"><div><h1>Результаты экзаменов</h1><p class="muted"><?= h($examStudent['last_name'] . ' ' . $examStudent['first_name']) ?> · группа <?= h($examStudent['group_number']) ?></p></div><a class="button" href="index.php?page=exam-create&student_id=<?= h($examStudent['id']) ?>">+ Добавить результат</a></div>
    <div class="table-wrap"><table><thead><tr><th>Дата</th><th>Курс</th><th>Дисциплина</th><th>Оценка</th><th>Действия</th></tr></thead><tbody>
    <?php foreach ($exams as $e): ?><tr><td><?= h($e['exam_date']) ?></td><td><?= h($e['study_year']) ?></td><td><?= h($e['discipline']) ?></td><td><?= h($e['grade']) ?></td><td class="actions"><a href="index.php?page=exam-edit&id=<?= h($e['id']) ?>">Редактировать</a><a href="index.php?page=exam-delete&id=<?= h($e['id']) ?>">Удалить</a></td></tr><?php endforeach; ?>
    <?php if (!$exams): ?><tr><td colspan="5" class="empty">Результатов пока нет.</td></tr><?php endif; ?>
    </tbody></table></div><p><a href="index.php">← К списку студентов</a></p>
<?php elseif ($page === 'exam-create' || $page === 'exam-edit'): ?>
    <h1><?= $page === 'exam-create' ? 'Добавление результата экзамена' : 'Редактирование результата' ?></h1>
    <?php foreach ($errors as $error): ?><p class="error"><?= h($error) ?></p><?php endforeach; ?>
    <form method="post" class="panel" id="exam-form">
        <label>Группа<select name="group_filter" id="group_filter" required><option value="">Выберите группу</option>
            <?php foreach ($groups as $group): ?><option value="<?= h($group['id']) ?>" <?= $examGroupId == $group['id'] ? 'selected' : '' ?>><?= h($group['group_number']) ?></option><?php endforeach; ?>
        </select></label>
        <label>Студент<select name="student_id" id="student_id" required><option value="">Выберите студента</option>
            <?php foreach ($students as $s): ?><option value="<?= h($s['id']) ?>" data-group="<?= h($s['group_id']) ?>" data-direction="<?= h($s['direction_id']) ?>" <?= $exam['student_id'] == $s['id'] ? 'selected' : '' ?>><?= h($s['last_name'] . ' ' . $s['first_name']) ?></option><?php endforeach; ?>
        </select></label>
        <label>Курс обучения на момент экзамена<select name="study_year" id="study_year"><?php for ($i=1; $i<=6; $i++): ?><option value="<?= $i ?>" <?= $exam['study_year'] == $i ? 'selected' : '' ?>><?= $i ?></option><?php endfor; ?></select></label>
        <label>Дисциплина<select name="discipline_id" id="discipline_id" required><option value="">Сначала выберите студента и курс</option>
            <?php foreach ($disciplineOptions as $discipline): ?><option value="<?= h($discipline['id']) ?>" data-direction="<?= h($discipline['direction_id']) ?>" data-year="<?= h($discipline['study_year']) ?>" <?= (int)$exam['discipline_id'] === (int)$discipline['id'] ? 'selected' : '' ?>><?= h($discipline['title']) ?></option><?php endforeach; ?>
        </select></label>
        <label>Дата экзамена<input type="date" name="exam_date" required value="<?= h($exam['exam_date']) ?>"></label>
        <label>Оценка<select name="grade"><?php foreach ([2,3,4,5] as $grade): ?><option value="<?= $grade ?>" <?= $exam['grade'] == $grade ? 'selected' : '' ?>><?= $grade ?></option><?php endforeach; ?></select></label>
        <p class="hint">Список дисциплин зависит от направления выбранного студента и курса на момент сдачи экзамена. Можно внести результат за предыдущий курс.</p>
        <div class="form-actions"><button class="button">Сохранить</button><a class="button secondary" href="index.php">Отмена</a></div>
    </form>

<?php elseif ($page === 'exam-delete'): ?>
    <h1>Удаление результата</h1><div class="panel"><p>Удалить результат экзамена студента <?= h($exam['last_name']) ?>?</p><form method="post" class="form-actions"><button class="button danger">Да, удалить</button><a class="button secondary" href="index.php?page=exams&student_id=<?= h($exam['sid']) ?>">Отмена</a></form></div>
<?php endif; ?>
</main>
<footer class="wrap footer">Лабораторная работа №8 · PHP + PDO + SQLite</footer>
<?php if ($page === 'exam-create' || $page === 'exam-edit'): ?>
<script>
(() => {
    const group = document.getElementById('group_filter');
    const student = document.getElementById('student_id');
    const year = document.getElementById('study_year');
    const discipline = document.getElementById('discipline_id');
    const students = Array.from(student.options).slice(1);
    const disciplines = Array.from(discipline.options).slice(1);
    const initialStudent = student.value;
    const initialDiscipline = discipline.value;
    function updateStudents() {
        const selectedGroup = group.value;
        students.forEach(option => { option.hidden = !!selectedGroup && option.dataset.group !== selectedGroup; });
        if (student.selectedOptions[0] && student.selectedOptions[0].hidden) student.value = '';
        updateDisciplines();
    }
    function updateDisciplines() {
        const selected = student.selectedOptions[0];
        const direction = selected ? selected.dataset.direction : '';
        const selectedYear = year.value;
        disciplines.forEach(option => { option.hidden = !(direction && option.dataset.direction === direction && option.dataset.year === selectedYear); });
        if (!discipline.selectedOptions[0] || discipline.selectedOptions[0].hidden) discipline.value = '';
        const available = disciplines.some(option => !option.hidden);
        discipline.options[0].textContent = available ? 'Выберите дисциплину' : 'Для выбранного направления и курса дисциплин нет';
    }
    group.addEventListener('change', updateStudents);
    student.addEventListener('change', updateDisciplines);
    year.addEventListener('change', updateDisciplines);
    if (initialStudent) group.value = students.find(option => option.value === initialStudent)?.dataset.group || group.value;
    updateStudents();
    if (initialDiscipline) discipline.value = initialDiscipline;
})();
</script>
<?php endif; ?>
</body></html>
