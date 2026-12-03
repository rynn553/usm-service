-- Run once on an existing database to add the Return outcome.
ALTER TABLE `service_requests`
  MODIFY `status` enum('in_progress','ready','completed','returned') NOT NULL DEFAULT 'in_progress',
  ADD COLUMN `returned_at` datetime DEFAULT NULL AFTER `completed_at`,
  ADD COLUMN `returned_by` int(10) UNSIGNED DEFAULT NULL AFTER `completed_by`,
  ADD KEY `fk_request_returner` (`returned_by`),
  ADD KEY `idx_return_date` (`returned_at`),
  ADD CONSTRAINT `fk_request_returner` FOREIGN KEY (`returned_by`) REFERENCES `users` (`id`);
