SELECT 'tabela', table_name, table_name, '', '', '' FROM information_schema.tables
 WHERE table_schema=database() AND table_type='BASE TABLE' AND LEFT(table_name,4)<>'seq_'
UNION ALL
SELECT 'sequencia', SUBSTRING(table_name,5), table_name, '', '', '' FROM information_schema.tables
 WHERE table_schema=database() AND LEFT(table_name,4)='seq_'
UNION ALL
SELECT 'coluna', table_name, column_name, '', '', '' FROM information_schema.columns
 WHERE table_schema=database() AND LEFT(table_name,4)<>'seq_'
UNION ALL
SELECT CASE WHEN index_name='PRIMARY' THEN 'pk' WHEN is_visible='YES' THEN 'indice' ELSE 'indice_invisivel' END, table_name, index_name,
 GROUP_CONCAT(IF(column_name IS NULL OR sub_part IS NOT NULL, '!', column_name) ORDER BY seq_in_index), '', '' FROM information_schema.statistics
 WHERE table_schema=database() AND LEFT(table_name,4)<>'seq_'
 GROUP BY table_name,index_name,is_visible
UNION ALL
SELECT 'fk', table_name, constraint_name, GROUP_CONCAT(column_name ORDER BY ordinal_position), referenced_table_name,
 GROUP_CONCAT(referenced_column_name ORDER BY ordinal_position) FROM information_schema.key_column_usage
 WHERE table_schema=database() AND referenced_table_schema=database()
 GROUP BY table_name,constraint_name,referenced_table_name
UNION ALL
SELECT IF(tc.constraint_type='UNIQUE','ak','check'),tc.table_name,tc.constraint_name,
 COALESCE(GROUP_CONCAT(k.column_name ORDER BY k.ordinal_position),''),'',''
 FROM information_schema.table_constraints tc LEFT JOIN information_schema.key_column_usage k
 ON k.table_schema=tc.table_schema AND k.table_name=tc.table_name AND k.constraint_name=tc.constraint_name
 WHERE tc.table_schema=database() AND tc.constraint_type IN ('UNIQUE','CHECK')
 GROUP BY tc.table_name,tc.constraint_type,tc.constraint_name;
