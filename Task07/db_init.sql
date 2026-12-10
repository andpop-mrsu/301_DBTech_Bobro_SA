PRAGMA foreign_keys = ON;

BEGIN TRANSACTION;

CREATE TABLE directions (
    direction_id INTEGER PRIMARY KEY,
    direction_name TEXT NOT NULL UNIQUE,
    education_level TEXT NOT NULL
        CHECK (education_level IN ('бакалавриат', 'магистратура', 'специалитет'))
);

CREATE TABLE academic_years (
    academic_year_id INTEGER PRIMARY KEY,
    year_name TEXT NOT NULL UNIQUE,
    start_date TEXT NOT NULL,
    end_date TEXT NOT NULL,
    CHECK (start_date < end_date)
);

CREATE TABLE study_groups (
    group_id INTEGER PRIMARY KEY,
    group_name TEXT NOT NULL UNIQUE,
    direction_id INTEGER NOT NULL,
    course_number INTEGER NOT NULL CHECK (course_number BETWEEN 1 AND 6),
    FOREIGN KEY (direction_id)
        REFERENCES directions(direction_id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
);

CREATE TABLE students (
    student_id INTEGER PRIMARY KEY,
    full_name TEXT NOT NULL,
    birth_date TEXT NOT NULL,
    gender TEXT NOT NULL
        CHECK (gender IN ('мужской', 'женский'))
);

CREATE TABLE student_group_history (
    history_id INTEGER PRIMARY KEY,
    student_id INTEGER NOT NULL,
    group_id INTEGER NOT NULL,
    academic_year_id INTEGER NOT NULL,
    UNIQUE (student_id, academic_year_id),
    FOREIGN KEY (student_id)
        REFERENCES students(student_id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    FOREIGN KEY (group_id)
        REFERENCES study_groups(group_id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    FOREIGN KEY (academic_year_id)
        REFERENCES academic_years(academic_year_id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
);

CREATE TABLE group_transitions (
    from_group_id INTEGER NOT NULL,
    to_group_id INTEGER NOT NULL,
    to_academic_year_id INTEGER NOT NULL,
    PRIMARY KEY (from_group_id, to_academic_year_id),
    FOREIGN KEY (from_group_id)
        REFERENCES study_groups(group_id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    FOREIGN KEY (to_group_id)
        REFERENCES study_groups(group_id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    FOREIGN KEY (to_academic_year_id)
        REFERENCES academic_years(academic_year_id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
);

CREATE TRIGGER promote_students_after_group_transition
AFTER INSERT ON group_transitions
BEGIN
    INSERT INTO student_group_history (student_id, group_id, academic_year_id)
    SELECT h.student_id, NEW.to_group_id, NEW.to_academic_year_id
    FROM student_group_history AS h
    WHERE h.group_id = NEW.from_group_id
      AND h.academic_year_id = (
          SELECT academic_year_id
          FROM academic_years
          WHERE end_date < (
              SELECT start_date
              FROM academic_years
              WHERE academic_year_id = NEW.to_academic_year_id
          )
          ORDER BY end_date DESC
          LIMIT 1
      )
      AND NOT EXISTS (
          SELECT 1
          FROM student_group_history AS existing
          WHERE existing.student_id = h.student_id
            AND existing.academic_year_id = NEW.to_academic_year_id
      );
END;

CREATE TABLE disciplines (
    discipline_id INTEGER PRIMARY KEY,
    discipline_name TEXT NOT NULL UNIQUE
);

CREATE TABLE curriculum (
    curriculum_id INTEGER PRIMARY KEY,
    direction_id INTEGER NOT NULL,
    discipline_id INTEGER NOT NULL,
    academic_year_id INTEGER NOT NULL,
    semester INTEGER NOT NULL CHECK (semester BETWEEN 1 AND 12),
    lecture_hours INTEGER NOT NULL DEFAULT 0 CHECK (lecture_hours >= 0),
    practice_hours INTEGER NOT NULL DEFAULT 0 CHECK (practice_hours >= 0),
    assessment_type TEXT NOT NULL
        CHECK (assessment_type IN ('экзамен', 'зачет')),
    UNIQUE (direction_id, discipline_id, academic_year_id, semester),
    FOREIGN KEY (direction_id)
        REFERENCES directions(direction_id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    FOREIGN KEY (discipline_id)
        REFERENCES disciplines(discipline_id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    FOREIGN KEY (academic_year_id)
        REFERENCES academic_years(academic_year_id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
);

CREATE TABLE assessments (
    assessment_id INTEGER PRIMARY KEY,
    student_id INTEGER NOT NULL,
    curriculum_id INTEGER NOT NULL,
    grade TEXT NOT NULL
        CHECK (grade IN ('2', '3', '4', '5', 'зачтено', 'не зачтено')),
    points INTEGER NOT NULL DEFAULT 0 CHECK (points BETWEEN 0 AND 100),
    assessment_date TEXT NOT NULL,
    UNIQUE (student_id, curriculum_id),
    FOREIGN KEY (student_id)
        REFERENCES students(student_id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    FOREIGN KEY (curriculum_id)
        REFERENCES curriculum(curriculum_id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
);

INSERT INTO directions (direction_id, direction_name, education_level) VALUES
(1, 'Прикладная математика и информатика', 'бакалавриат'),
(2, 'Информационные системы и технологии', 'бакалавриат');

INSERT INTO academic_years (academic_year_id, year_name, start_date, end_date) VALUES
(1, '2025/2026', '2025-09-01', '2026-08-31'),
(2, '2026/2027', '2026-09-01', '2027-08-31');

INSERT INTO study_groups (group_id, group_name, direction_id, course_number) VALUES
(1, '303', 1, 3),
(2, '403', 1, 4),
(3, '304', 2, 3),
(4, '404', 2, 4);

INSERT INTO students (student_id, full_name, birth_date, gender) VALUES
(1, 'Иванов Иван Иванович', '2005-04-12', 'мужской'),
(2, 'Петрова Анна Сергеевна', '2005-08-23', 'женский'),
(3, 'Сидоров Максим Олегович', '2005-02-17', 'мужской'),
(4, 'Смирнова Мария Андреевна', '2005-11-05', 'женский');

INSERT INTO student_group_history (student_id, group_id, academic_year_id) VALUES
(1, 1, 1),
(2, 1, 1),
(3, 3, 1),
(4, 3, 1);

INSERT INTO group_transitions (from_group_id, to_group_id, to_academic_year_id) VALUES
(1, 2, 2),
(3, 4, 2);

INSERT INTO disciplines (discipline_id, discipline_name) VALUES
(1, 'Базы данных'),
(2, 'Программирование'),
(3, 'Математический анализ'),
(4, 'Дискретная математика');

INSERT INTO curriculum
    (curriculum_id, direction_id, discipline_id, academic_year_id, semester,
     lecture_hours, practice_hours, assessment_type)
VALUES
(1, 1, 1, 1, 5, 36, 36, 'экзамен'),
(2, 1, 2, 1, 5, 30, 60, 'экзамен'),
(3, 1, 3, 1, 5, 48, 32, 'зачет'),
(4, 2, 1, 1, 5, 36, 36, 'экзамен'),
(5, 2, 4, 1, 5, 32, 32, 'зачет');

INSERT INTO assessments
    (student_id, curriculum_id, grade, points, assessment_date)
VALUES
(1, 1, '5', 95, '2026-01-15'),
(2, 1, '4', 82, '2026-01-15'),
(1, 2, '4', 85, '2026-01-20'),
(2, 2, '5', 96, '2026-01-20'),
(3, 4, '3', 68, '2026-01-15'),
(4, 4, '2', 45, '2026-01-15'),
(3, 5, 'зачтено', 75, '2026-01-22'),
(4, 5, 'не зачтено', 40, '2026-01-22');

COMMIT;
