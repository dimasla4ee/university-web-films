-- =====================================================================
-- Работа № 3: аналитические запросы киносервиса.
-- Все запросы используют параметры или константы и индексы из 002_indexes.sql.
-- Проверено на MariaDB 11.4.5 (результаты — в отчёте, таблица 6).
-- =====================================================================

-- Q1. Фильмы с жанрами (без N+1: жанры собираются одним запросом через JOIN)
SELECT m.id,
       m.title,
       m.year,
       m.average_rating,
       m.ratings_count,
       GROUP_CONCAT(g.name ORDER BY g.name SEPARATOR ', ') AS genres
FROM movies m
LEFT JOIN movie_genres mg ON mg.movie_id = m.id
LEFT JOIN genres g ON g.id = mg.genre_id
GROUP BY m.id
ORDER BY m.title
LIMIT 20;

-- Q2. Средняя оценка и число голосов по каждому фильму
SELECT m.id,
       m.title,
       ROUND(AVG(r.score), 2) AS avg_score,
       COUNT(r.id)            AS votes
FROM movies m
LEFT JOIN ratings r ON r.movie_id = m.id
GROUP BY m.id
ORDER BY votes DESC, avg_score DESC
LIMIT 20;

-- Q3. Топ-10 фильмов с порогом голосов (защита от «одного голоса»)
SELECT m.id,
       m.title,
       m.average_rating,
       m.ratings_count
FROM movies m
WHERE m.ratings_count >= 5
ORDER BY m.average_rating DESC, m.ratings_count DESC
LIMIT 10;

-- Q4. Активность пользователей: комментарии и оценки
SELECT u.id,
       u.username,
       COUNT(DISTINCT c.id) AS comments,
       COUNT(DISTINCT r.id) AS ratings,
       MAX(c.created_at)    AS last_activity
FROM users u
LEFT JOIN comments c ON c.user_id = u.id AND c.status = 'published'
LEFT JOIN ratings  r ON r.user_id = u.id
GROUP BY u.id
ORDER BY comments DESC, ratings DESC, u.username;

-- Q5. Фильмы без комментариев (LEFT JOIN + IS NULL вместо NOT IN)
SELECT m.id, m.title, m.year
FROM movies m
LEFT JOIN comments c ON c.movie_id = m.id AND c.status = 'published'
WHERE c.id IS NULL
ORDER BY m.title
LIMIT 50;

-- Q6. Комментарии фильма с постраничной выборкой (покрывается индексом
-- idx_comments_movie_status_date: movie_id, status, created_at)
SELECT c.id, c.body, c.created_at, u.username
FROM comments c
JOIN users u ON u.id = c.user_id
WHERE c.movie_id = 12
  AND c.status = 'published'
ORDER BY c.created_at DESC
LIMIT 10 OFFSET 0;

-- Q7. Лента модерации: последние комментарии по всем фильмам
-- (индекс idx_comments_status_date на (status, created_at))
SELECT c.id, c.movie_id, c.body, c.status, c.created_at
FROM comments c
WHERE c.status = 'hidden'
ORDER BY c.created_at DESC
LIMIT 20;

-- Q8. Каталог с фильтром по жанру и сортировкой (индексы movie_genres + movies)
SELECT m.id, m.title, m.average_rating
FROM movies m
JOIN movie_genres mg ON mg.movie_id = m.id
WHERE mg.genre_id = 3
ORDER BY m.average_rating DESC
LIMIT 20;

-- Q9. Полнотекстовый поиск (доп. задание): сравнение с LIKE
-- LIKE '%строка%' не использует индекс — полный проход;
-- FULLTEXT по (title, description) даёт MATCH ... AGAINST.
ALTER TABLE movies ADD FULLTEXT INDEX ft_movies_title_description (title, description);

SELECT m.id, m.title, MATCH(m.title, m.description) AGAINST ('город' IN NATURAL LANGUAGE MODE) AS relevance
FROM movies m
WHERE MATCH(m.title, m.description) AGAINST ('город' IN NATURAL LANGUAGE MODE)
ORDER BY relevance DESC
LIMIT 20;

-- Q10. Проверка отсутствия дублей оценок (должно вернуть 0 строк)
SELECT user_id, movie_id, COUNT(*) AS cnt
FROM ratings
GROUP BY user_id, movie_id
HAVING cnt > 1;
