-- =====================================================================
-- DISTRICARNES - CAMBIAR EL ROL "trabajo" POR "cliente"
-- Supabase > SQL Editor > New query > pegar todo > Run
--
-- Administradores y empleados no cambian. Se puede repetir sin problema.
-- =====================================================================
BEGIN;
ALTER TABLE usuario DROP CONSTRAINT IF EXISTS usuario_rol_check;
UPDATE usuario SET rol = 'cliente' WHERE rol = 'trabajo';
ALTER TABLE usuario ADD CONSTRAINT usuario_rol_check CHECK (rol IN ('admin', 'empleado', 'cliente'));
ALTER TABLE usuario ALTER COLUMN rol SET DEFAULT 'cliente';
COMMIT;

-- Resultado: ya no debe aparecer "trabajo"
SELECT rol, COUNT(*) AS usuarios FROM usuario GROUP BY rol ORDER BY rol;
