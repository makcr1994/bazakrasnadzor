# ПАТЧ-v53: журнал отсутствия — порядок полей формы

**Файл:** `page/zhurnaly/zhurnal-otsutstviya.php`.

**Изменение:** в форме «Добавить запись» поля переставлены:
- было: Ряд 1 = [дата отсутствия][время отбытия], Ряд 2 = [время прибытия][ФИО];
- стало: Ряд 1 = [ФИО][дата отсутствия], Ряд 2 = [время отбытия][время прибытия].

Третий ряд (организация/адрес) не менялся. CSS не менялся (`.form-row` — уже
двухколоночная сетка). PHP-логика не менялась.

## Установка

```bash
cd /opt/baza1-src
cp <путь из патча>/zhurnal-otsutstviya.php page/zhurnaly/zhurnal-otsutstviya.php
git add page/zhurnaly/zhurnal-otsutstviya.php PATCH-v53-absence-journal-layout.md
git commit -m "v53: journal-otsutstviya form layout (FIO+date row, depart+arrival row)"
git push      # хук зеркалит; CI запустит php -l
bash scripts/deploy.sh
```

**Проверка после установки** (сделает Алиса через канал): CHECK smoke + статус
пайплайна (GITLAB pipelines 3). Визуально форму смотрите на странице
«Журнал отсутствия» — раскладка рядов как указано выше.
