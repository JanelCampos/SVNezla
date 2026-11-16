SET @columna_fecha_limite_existe := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'ventas'
      AND COLUMN_NAME = 'Fecha_Limite_Pago'
);

SET @sql_agregar_fecha_limite := IF(
    @columna_fecha_limite_existe = 0,
    'ALTER TABLE `ventas` ADD COLUMN `Fecha_Limite_Pago` date DEFAULT NULL AFTER `vuelto`',
    'SELECT 1'
);

PREPARE stmt_fecha_limite FROM @sql_agregar_fecha_limite;
EXECUTE stmt_fecha_limite;
DEALLOCATE PREPARE stmt_fecha_limite;
