<?php
declare(strict_types=1);

/**
 * Менеджер XML-данных учебной группы.
 * Запуск: php manager.php
 */
const XML_FILE = __DIR__ . '/students.xml';

function createDocument(): DOMDocument {
    $dom = new DOMDocument('1.0', 'UTF-8');
    $dom->formatOutput = true;
    $root = $dom->createElement('students');
    $dom->appendChild($root);
    return $dom;
}

function loadDocument(): DOMDocument {
    if (!file_exists(XML_FILE)) {
        $dom = createDocument();
        if ($dom->save(XML_FILE) === false) {
            throw new RuntimeException('Не удалось создать students.xml. Проверьте права на каталог.');
        }
        return $dom;
    }

    $dom = new DOMDocument('1.0', 'UTF-8');
    $dom->formatOutput = true;
    $previous = libxml_use_internal_errors(true);
    $loaded = $dom->load(XML_FILE, LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    if (!$loaded || !$dom->documentElement || $dom->documentElement->tagName !== 'students') {
        throw new RuntimeException('students.xml повреждён или имеет неверную корневую структуру.');
    }
    return $dom;
}

function saveDocument(DOMDocument $dom): void {
    $bytes = $dom->save(XML_FILE);
    if ($bytes === false) {
        throw new RuntimeException('Ошибка сохранения students.xml. Проверьте права на каталог.');
    }
    echo "Сохранено: {$bytes} байт.\n";
}

function findStudent(DOMDocument $dom, string $id): ?DOMElement {
    foreach ($dom->getElementsByTagName('student') as $student) {
        if ($student instanceof DOMElement && $student->getAttribute('id') === $id) {
            return $student;
        }
    }
    return null;
}

function validateStudent(string $id, string $name, string $group, float $grade): void {
    if ($id === '' || !preg_match('/^[A-Za-z0-9_-]+$/', $id)) {
        throw new InvalidArgumentException('ID обязателен и может содержать латинские буквы, цифры, _ и -.');
    }
    if (trim($name) === '' || trim($group) === '') {
        throw new InvalidArgumentException('Имя и группа не должны быть пустыми.');
    }
    if ($grade < 0 || $grade > 5) {
        throw new InvalidArgumentException('Средний балл должен быть в диапазоне от 0 до 5.');
    }
}

function addStudent(DOMDocument $dom, string $id, string $name, string $group, float $grade): void {
    validateStudent($id, $name, $group, $grade);
    if (findStudent($dom, $id) !== null) {
        throw new RuntimeException("Студент с ID {$id} уже существует.");
    }

    $student = $dom->createElement('student');
    $student->setAttribute('id', $id);
    $student->appendChild($dom->createElement('name'))->appendChild($dom->createTextNode($name));
    $student->appendChild($dom->createElement('group'))->appendChild($dom->createTextNode($group));
    $student->appendChild($dom->createElement('averageGrade', number_format($grade, 2, '.', '')));
    $dom->documentElement->appendChild($student);
}

function updateAverageGrade(DOMDocument $dom, string $id, float $grade): bool {
    if ($grade < 0 || $grade > 5) {
        throw new InvalidArgumentException('Средний балл должен быть в диапазоне от 0 до 5.');
    }
    $student = findStudent($dom, $id);
    if ($student === null) return false;

    $gradeNode = $student->getElementsByTagName('averageGrade')->item(0);
    if ($gradeNode === null) {
        $student->appendChild($dom->createElement('averageGrade', number_format($grade, 2, '.', '')));
    } else {
        $gradeNode->nodeValue = number_format($grade, 2, '.', '');
    }
    return true;
}

function removeStudent(DOMDocument $dom, string $id): bool {
    $student = findStudent($dom, $id);
    if ($student === null) return false;
    $parent = $student->parentNode;
    if ($parent === null) return false;
    $parent->removeChild($student);
    return true;
}

function listStudents(DOMDocument $dom): void {
    $students = $dom->getElementsByTagName('student');
    if ($students->length === 0) {
        echo "Список студентов пуст.\n";
        return;
    }
    printf("%-8s | %-24s | %-10s | %s\n", 'ID', 'Имя', 'Группа', 'Средний балл');
    echo str_repeat('-', 62) . "\n";
    foreach ($students as $student) {
        printf("%-8s | %-24s | %-10s | %s\n",
            $student->getAttribute('id'),
            $student->getElementsByTagName('name')->item(0)?->textContent ?? '',
            $student->getElementsByTagName('group')->item(0)?->textContent ?? '',
            $student->getElementsByTagName('averageGrade')->item(0)?->textContent ?? '');
    }
}

function seedIfEmpty(DOMDocument $dom): void {
    if ($dom->getElementsByTagName('student')->length > 0) return;
    $initial = [
        ['1', 'Иванов Иван', 'ИСП-41', 4.70],
        ['2', 'Петрова Анна', 'ИСП-41', 4.90],
        ['3', 'Сидоров Максим', 'ИСП-41', 3.80],
        ['4', 'Кузнецова Мария', 'ИСП-42', 4.60],
        ['5', 'Смирнов Алексей', 'ИСП-42', 4.10],
    ];
    foreach ($initial as [$id, $name, $group, $grade]) {
        addStudent($dom, $id, $name, $group, (float)$grade);
    }
    saveDocument($dom);
}

function ask(string $prompt): string {
    echo $prompt;
    return trim((string)fgets(STDIN));
}

try {
    if (!class_exists(DOMDocument::class)) {
        throw new RuntimeException('Для работы требуется расширение PHP DOM (обычно пакет php-xml).');
    }
    $dom = loadDocument();
    seedIfEmpty($dom);

    while (true) {
        echo "\n=== МЕНЕДЖЕР СТУДЕНТОВ XML ===\n";
        echo "1. Показать студентов\n2. Добавить студента\n3. Изменить средний балл\n4. Удалить студента\n0. Выход\n";
        $choice = ask('Выберите действие: ');

        try {
            switch ($choice) {
                case '1':
                    listStudents($dom);
                    break;
                case '2':
                    $id = ask('ID: ');
                    $name = ask('Имя: ');
                    $group = ask('Группа: ');
                    $grade = (float)str_replace(',', '.', ask('Средний балл (0–5): '));
                    addStudent($dom, $id, $name, $group, $grade);
                    saveDocument($dom);
                    echo "Студент добавлен.\n";
                    break;
                case '3':
                    $id = ask('ID студента: ');
                    $grade = (float)str_replace(',', '.', ask('Новый средний балл (0–5): '));
                    if (!updateAverageGrade($dom, $id, $grade)) {
                        echo "Студент с ID {$id} не найден.\n";
                    } else {
                        saveDocument($dom);
                        echo "Средний балл обновлён.\n";
                    }
                    break;
                case '4':
                    $id = ask('ID студента для удаления: ');
                    if (!removeStudent($dom, $id)) {
                        echo "Студент с ID {$id} не найден.\n";
                    } else {
                        saveDocument($dom);
                        echo "Студент удалён.\n";
                    }
                    break;
                case '0':
                    echo "Работа завершена.\n";
                    exit(0);
                default:
                    echo "Неизвестная команда.\n";
            }
        } catch (Throwable $e) {
            echo 'Ошибка: ' . $e->getMessage() . "\n";
        }
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Критическая ошибка: ' . $e->getMessage() . "\n");
    exit(1);
}
