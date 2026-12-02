-- Makes the diary BLANK: deletes every diary, comment, reaction and view count.
-- Run once in phpMyAdmin > diary_db > SQL > Go.   (Cannot be undone.)
USE diary_db;
DELETE FROM comments;
DELETE FROM reactions;
DELETE FROM diary_views;
DELETE FROM diaries;
