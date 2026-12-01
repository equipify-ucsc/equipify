-- PENDING one-time additive extension after 033_create_notifications.sql.
-- Independent of Prompts 2-4 DDL; install before enabling Prompt 6 writers.
-- Isolated tests only until manifest and production rollout are approved.
ALTER TABLE notifications
    ADD event_key VARCHAR(120) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL,
    ADD UNIQUE INDEX uq_notifications_user_event(user_id,event_key);
-- Existing notifications keep NULL keys; no historical backfill or dedup deletion.
