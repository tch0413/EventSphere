CREATE TABLE IF NOT EXISTS automation_executions (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, operation VARCHAR(64) NOT NULL,
 entity_id BIGINT UNSIGNED NULL, outcome ENUM('success','review','failed') NOT NULL, detail VARCHAR(500) NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX es_automation_recent(operation,created_at), INDEX es_automation_outcome(outcome,created_at)
) ENGINE=InnoDB;
