# Замеры производительности (работа № 3)

СУБД: 11.4.5-MariaDB
Дата: 11.12.2026 11:31
Число повторов: 5, метрика — медиана времени выполнения.

| Запрос | Медиана до, мс | Медиана после, мс | Изменение |
|---|---:|---:|---:|
| Q1 каталог по жанру + сортировка по рейтингу | 5.188 | 4.346 | +16.2 % |
| Q2 лента модерации (последние комментарии) | 2.578 | 0.248 | +90.4 % |
| Q3 топ-10 по рейтингу с порогом голосов | 2.378 | 0.181 | +92.4 % |

| Запрос | EXPLAIN до | EXPLAIN после |
|---|---|---|
| Q1 каталог по жанру + сортировка по рейтингу | `table=mg type=ref key=idx_movie_genres_genre rows=2792 Extra=Using index; Using temporary; Using filesort; table=m type=eq_ref key=PRIMARY rows=1 Extra=` | `table=mg type=ref key=idx_movie_genres_genre_movie rows=2792 Extra=Using index; Using temporary; Using filesort; table=m type=eq_ref key=PRIMARY rows=1 Extra=` |
| Q2 лента модерации (последние комментарии) | `table=c type=ALL key=NULL rows=10030 Extra=Using where; Using filesort` | `table=c type=range key=idx_comments_status_date rows=10030 Extra=Using where` |
| Q3 топ-10 по рейтингу с порогом голосов | `table=m type=ALL key=NULL rows=10020 Extra=Using where; Using filesort` | `table=m type=index key=idx_movies_rating_count rows=10 Extra=Using where` |

Число строк в таблицах: movies=10020, comments=10030, ratings=10020, movie_genres=14008
