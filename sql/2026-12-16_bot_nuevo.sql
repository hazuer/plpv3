-- Bot de WhatsApp nuevo. Ejecutar una sola vez en la base de producción, antes de subir los archivos.
-- No cambia datos: todas las ubicaciones siguen con el bot clásico hasta activarlo en Admin > Bot.

ALTER TABLE cat_location
  ADD COLUMN bot_version TINYINT NOT NULL DEFAULT 1 COMMENT '1 = bot clásico, 2 = bot nuevo';

CREATE TABLE IF NOT EXISTS waba_bot_state (
  phone          VARCHAR(20)  NOT NULL,
  id_location    INT          NOT NULL,
  last_key       VARCHAR(100) DEFAULT NULL COMMENT 'última respuesta del bot',
  last_at        DATETIME     DEFAULT NULL,
  thanks_at      DATETIME     DEFAULT NULL,
  handoff_at     DATETIME     DEFAULT NULL COMMENT 'cuándo se le avisó que lo atiende una persona',
  media_at       DATETIME     DEFAULT NULL COMMENT 'última foto o documento',
  pending_log    INT          DEFAULT NULL COMMENT 'waba_callbacks.id_log que espera a una persona',
  pending_reason VARCHAR(80)  DEFAULT NULL,
  PRIMARY KEY (phone, id_location),
  KEY waba_bot_state_pending_IDX (id_location, pending_log)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
