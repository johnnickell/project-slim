-- Canonical PostgreSQL 17 structure, not table contents, sequence positions, OIDs or owner/ACL data.
WITH relations AS (
    SELECT c.*, c.relname = 'doctrine_migration_versions' AS history
    FROM pg_class c WHERE c.relnamespace = current_schema()::regnamespace
), objects AS (
    SELECT history, 'relations' AS category, jsonb_build_array(relname, relkind, relpersistence, relrowsecurity,
        relforcerowsecurity, relhasrules, relispartition, reloptions) AS definition
    FROM relations WHERE relkind NOT IN ('i', 'I')
    UNION ALL
    SELECT r.history, 'columns', jsonb_build_array(r.relname, a.attnum, a.attname, format_type(a.atttypid, a.atttypmod),
        a.attnotnull, a.attidentity, a.attgenerated, a.attcollation::regcollation::text, pg_get_expr(d.adbin, d.adrelid))
    FROM relations r JOIN pg_attribute a ON a.attrelid = r.oid
    LEFT JOIN pg_attrdef d ON d.adrelid = r.oid AND d.adnum = a.attnum
    WHERE r.relkind NOT IN ('i', 'I', 'S') AND a.attnum > 0 AND NOT a.attisdropped
    UNION ALL
    SELECT r.history, 'constraints', jsonb_build_array(r.relname, c.conname, pg_get_constraintdef(c.oid), c.convalidated)
    FROM relations r JOIN pg_constraint c ON c.conrelid = r.oid
    UNION ALL
    SELECT r.history, 'indexes', jsonb_build_array(r.relname, pg_get_indexdef(i.indexrelid, 0, true),
        i.indisvalid, i.indisready, i.indislive, i.indisreplident)
    FROM relations r JOIN pg_index i ON i.indrelid = r.oid
    UNION ALL
    SELECT r.history, 'triggers', jsonb_build_array(r.relname, t.tgname, pg_get_triggerdef(t.oid, true), t.tgenabled)
    FROM relations r JOIN pg_trigger t ON t.tgrelid = r.oid WHERE NOT t.tgisinternal
    UNION ALL
    SELECT r.history, 'constraint triggers', jsonb_build_array(r.relname, c.conname, t.tgtype, t.tgenabled)
    FROM relations r JOIN pg_trigger t ON t.tgrelid = r.oid
    JOIN pg_constraint c ON c.oid = t.tgconstraint WHERE t.tgisinternal
    UNION ALL
    SELECT r.history, 'sequences', jsonb_build_array(r.relname, s.seqtypid::regtype::text, s.seqstart,
        s.seqincrement, s.seqmax, s.seqmin, s.seqcache, s.seqcycle, owner.relname, a.attname, d.deptype)
    FROM relations r JOIN pg_sequence s ON s.seqrelid = r.oid
    LEFT JOIN pg_depend d ON d.classid = 'pg_class'::regclass AND d.objid = r.oid
        AND d.refclassid = 'pg_class'::regclass AND d.deptype IN ('a', 'i')
    LEFT JOIN relations owner ON owner.oid = d.refobjid
    LEFT JOIN pg_attribute a ON a.attrelid = d.refobjid AND a.attnum = d.refobjsubid
    UNION ALL
    SELECT FALSE, 'functions', jsonb_build_array(p.proname, p.prokind, pg_get_function_arguments(p.oid),
        pg_get_function_result(p.oid), l.lanname, p.prosrc, p.probin, p.proisstrict, p.proretset, p.provolatile,
        p.prosecdef, p.proleakproof, p.proparallel, p.procost, p.prorows, p.proconfig)
    FROM pg_proc p JOIN pg_language l ON l.oid = p.prolang WHERE p.pronamespace = current_schema()::regnamespace
    UNION ALL
    SELECT FALSE, 'types', jsonb_build_array(typname, typtype)
    FROM pg_type WHERE typnamespace = current_schema()::regnamespace AND typrelid = 0 AND typelem = 0
)
SELECT (CASE WHEN history THEN 'history ' ELSE '' END) || category AS category,
    jsonb_agg(definition ORDER BY definition::text COLLATE "C")::text AS structure
FROM objects GROUP BY history, category ORDER BY history, category COLLATE "C";
