<?php
declare(strict_types=1);
/** Search expressions must be application-owned SQL, never request values. */
function esSearchSql(array $fields,string $term,array &$params): string {
 if(preg_match('/^#[0-9]+$/D',$term))$term=substr($term,1);
 $parts=[];foreach($fields as $field){$parts[]="LOCATE(LOWER(?),LOWER(COALESCE(CAST($field AS CHAR),'')))>0";$params[]=$term;}
 return '('.implode(' OR ',$parts).')';
}
