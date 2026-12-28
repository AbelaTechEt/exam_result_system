<?php
require_once __DIR__.'/includes/bootstrap.php';
require_role(['admin','instructor']);

$q=trim((string)($_GET['q']??''));
$where="a.status='published'";
$params=[];
if($q!==''){
    $where.=' AND (u.full_name LIKE :q1 OR u.student_number LIKE :q2 OR e.title LIKE :q3 OR s.name LIKE :q4)';
    $like='%'.$q.'%';
    $params=['q1'=>$like,'q2'=>$like,'q3'=>$like,'q4'=>$like];
}

$st=$pdo->prepare("SELECT u.full_name,u.student_number,e.title,s.name AS subject_name,a.score,e.total_marks,e.pass_marks,ROUND(a.score/e.total_marks*100,1) AS percentage,a.submitted_at FROM attempts a JOIN users u ON u.id=a.student_id JOIN exams e ON e.id=a.exam_id JOIN subjects s ON s.id=e.subject_id WHERE $where ORDER BY a.submitted_at DESC");
$st->execute($params);

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="exam-results-'.date('Y-m-d').'.csv"');
header('X-Content-Type-Options: nosniff');
$out=fopen('php://output','w');
fwrite($out,"\xEF\xBB\xBF");
fputcsv($out,['Student','Student number','Exam','Subject','Score','Total marks','Pass marks','Percentage','Submitted']);
foreach($st->fetchAll() as $row){
    $safe=[];
    foreach($row as $value){
        $value=(string)$value;
        if(preg_match('/^[\s]*[=+\-@\t\r]/u',$value)) $value="'".$value;
        $safe[]=$value;
    }
    fputcsv($out,$safe);
}
fclose($out);
exit;