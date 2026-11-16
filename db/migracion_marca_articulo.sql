SET @columna_marca_existe := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'articulos'
      AND COLUMN_NAME = 'Marca'
);

SET @sql_agregar_marca := IF(
    @columna_marca_existe = 0,
    'ALTER TABLE `articulos` ADD COLUMN `Marca` varchar(100) DEFAULT NULL AFTER `Nombre`',
    'SELECT 1'
);

PREPARE stmt_marca FROM @sql_agregar_marca;
EXECUTE stmt_marca;
DEALLOCATE PREPARE stmt_marca;
