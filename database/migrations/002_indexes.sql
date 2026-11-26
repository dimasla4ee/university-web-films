-- 002 — вторичные индексы (работа № 3, задание 3 и критерий 1).
-- До этой миграции замеры выполняются на «голой» схеме из 001,
-- после — те же запросы повторяются и сравниваются через EXPLAIN.

-- Каталог: фильтр по жанру + сортировка по рейтингу/году.
-- Составной индекс покрывает WHERE + ORDER BY, поэтому MySQL не сортирует файлом.
CREATE INDEX idx_movies_year ON movies (year);
CREATE INDEX idx_movies_rating ON movies (average_rating);
CREATE INDEX idx_movies_title ON movies (title);

-- Жанр -> фильмы (обратное направление M:N). PK (movie_id, genre_id) уже есть,
-- но выборка «все фильмы жанра» использует genre_id как первое поле.
CREATE INDEX idx_movie_genres_genre_movie ON movie_genres (genre_id, movie_id);

-- Комментарии фильма: WHERE movie_id = ? AND status = ? ORDER BY created_at DESC
CREATE INDEX idx_comments_movie_status_date ON comments (movie_id, status, created_at);

-- «Комментарии пользователя за период» (rate limit и активность пользователей)
CREATE INDEX idx_comments_user_date ON comments (user_id, created_at);

-- Лента модерации: WHERE status = ? ORDER BY created_at DESC
CREATE INDEX idx_comments_status_date ON comments (status, created_at);

-- Топ фильмов: средняя оценка при пороге голосов
CREATE INDEX idx_movies_rating_count ON movies (average_rating, ratings_count);

-- Оценки: уникальный индекс (user_id, movie_id) уже есть, добавляем поиск по фильму
-- с покрытием сортировки (агрегаты считаются по movie_id).
CREATE INDEX idx_ratings_movie_score ON ratings (movie_id, score);
