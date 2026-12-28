<?php
require_once __DIR__.'/includes/bootstrap.php';
require_role(['admin','instructor']);

$attemptId=(int)($_GET['id']??$_POST['attempt_id']??0);
$errors=[];

if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    if(($_POST['task']??'')==='delete_attempt'){
        $pdo->beginTransaction();
        try{
            $st=$pdo->prepare('SELECT status FROM attempts WHERE id=:id FOR UPDATE');
            $st->execute(['id'=>$attemptId]);
            $attemptRow=$st->fetch();
            if(!$attemptRow)throw new RuntimeException('Attempt not found.');
            if($attemptRow['status']==='published')throw new RuntimeException('Published results cannot be deleted through ordinary grading.');
            $st=$pdo->prepare('DELETE FROM attempts WHERE id=:id');
            $st->execute(['id'=>$attemptId]);
            $pdo->commit();
            flash('success','Attempt and its result record were deleted.');
            redirect('grade.php');
        }catch(Throwable $e){
            if($pdo->inTransaction())$pdo->rollBack();
            log_exception($e);
            $errors[]=$e instanceof RuntimeException?$e->getMessage():'Attempt could not be deleted.';
        }
    }else{
    $marks=$_POST['marks']??[];
    if(!is_array($marks))$marks=[];
    $pdo->beginTransaction();
    try{
        $st=$pdo->prepare('SELECT a.id,a.exam_id,a.status,a.submitted_at FROM attempts a WHERE a.id=:id FOR UPDATE');
        $st->execute(['id'=>$attemptId]);
        $attemptRow=$st->fetch();
        if(!$attemptRow)throw new RuntimeException('Attempt not found.');
        if($attemptRow['status']==='published')throw new RuntimeException('Published results cannot be edited through ordinary grading.');
        if($attemptRow['submitted_at']===null||!in_array($attemptRow['status'],['pending_review','graded'],true)){
            throw new RuntimeException('Only submitted attempts can be graded or published.');
        }

        $answers=$pdo->prepare('SELECT an.id,an.question_id,an.awarded_marks,q.points FROM answers an JOIN questions q ON q.id=an.question_id AND q.exam_id=:exam WHERE an.attempt_id=:id');
        $answers->execute(['exam'=>$attemptRow['exam_id'],'id'=>$attemptId]);
        $all=$answers->fetchAll();
        $questionCount=$pdo->prepare('SELECT COUNT(*) FROM questions WHERE exam_id=:exam');
        $questionCount->execute(['exam'=>$attemptRow['exam_id']]);
        $expectedQuestionCount=(int)$questionCount->fetchColumn();
        if(!$expectedQuestionCount||count($all)!==$expectedQuestionCount||array_filter($all,static fn($answer)=>$answer['awarded_marks']===null)){
            throw new RuntimeException('This submitted attempt is incomplete and cannot be graded or published.');
        }

        $submittedIds=[];
        foreach($marks as $answerId=>$raw){
            if(!is_string($answerId)&&!is_int($answerId))throw new RuntimeException('Invalid answer record.');
            $submittedIds[(int)$answerId]=true;
        }
        if(count($submittedIds)!==count($all))throw new RuntimeException('Each submitted answer must receive a valid mark.');

        $sum=0.0;
        foreach($all as $ans){
            $answerId=(int)$ans['id'];
            if(!isset($submittedIds[$answerId])||!array_key_exists((string)$answerId,$marks)&&!array_key_exists($answerId,$marks)){
                throw new RuntimeException('Each submitted answer must receive a valid mark.');
            }
            $raw=$marks[$answerId]??$marks[(string)$answerId]??null;
            if(!is_numeric($raw)||(float)$raw<0)throw new RuntimeException('Each awarded mark must be a non-negative number.');
            $value=(float)$raw;
            $max=(float)$ans['points'];
            if($value>$max)throw new RuntimeException('Awarded marks cannot exceed a question’s point value.');
            $sum+=$value;
            $up=$pdo->prepare('UPDATE answers SET awarded_marks=:marks,reviewed_by=:reviewer,reviewed_at=NOW() WHERE id=:id AND attempt_id=:attempt');
            $up->execute(['marks'=>$value,'reviewer'=>current_user()['id'],'id'=>$answerId,'attempt'=>$attemptId]);
        }

        $ex=$pdo->prepare('SELECT total_marks FROM exams WHERE id=:id');
        $ex->execute(['id'=>$attemptRow['exam_id']]);
        if($sum>(float)$ex->fetchColumn())throw new RuntimeException('Attempt score cannot exceed the exam total.');

        $status=isset($_POST['publish'])?'published':'graded';
        $up=$pdo->prepare('UPDATE attempts SET score=:score,status=:status WHERE id=:id');
        $up->execute(['score'=>$sum,'status'=>$status,'id'=>$attemptId]);
        $pdo->commit();
        flash('success',$status==='published'?'Marks saved and result published to the student.':'Marks saved. Result remains private until published.');
        redirect('grade.php?id='.$attemptId);
    }catch(Throwable $e){
        if($pdo->inTransaction())$pdo->rollBack();
        log_exception($e);
        $errors[]=$e instanceof RuntimeException?$e->getMessage():'Grading could not be saved.';
    }
    }
}

$attempt=null;
$answers=[];
if($attemptId){
    $st=$pdo->prepare("SELECT a.*,u.full_name,u.student_number,e.title,e.total_marks,e.pass_marks,s.name AS subject_name FROM attempts a JOIN users u ON u.id=a.student_id JOIN exams e ON e.id=a.exam_id JOIN subjects s ON s.id=e.subject_id WHERE a.id=:id AND a.status<>'published'");
    $st->execute(['id'=>$attemptId]);
    $attempt=$st->fetch();
    if($attempt){
        $st=$pdo->prepare('SELECT an.id AS answer_id,an.answer_text,an.awarded_marks,q.question_text,q.question_type,q.correct_answer,q.points FROM answers an JOIN questions q ON q.id=an.question_id WHERE an.attempt_id=:id ORDER BY q.sort_order,q.id');
        $st->execute(['id'=>$attemptId]);
        $answers=$st->fetchAll();
    }else{
        $st=$pdo->prepare("SELECT status FROM attempts WHERE id=:id AND status='published'");
        $st->execute(['id'=>$attemptId]);
        if($st->fetch()&&!in_array('This result is already published and cannot be edited through ordinary grading.',$errors,true))$errors[]='This result is already published and cannot be edited through ordinary grading.';
    }
}

$queue=$pdo->query("SELECT a.id,a.status,a.score,a.submitted_at,u.full_name,u.student_number,e.title,e.total_marks FROM attempts a JOIN users u ON u.id=a.student_id JOIN exams e ON e.id=a.exam_id WHERE a.status IN ('graded','pending_review') ORDER BY (a.status='pending_review') DESC,a.submitted_at DESC")->fetchAll();
$pageTitle='Grading';
require __DIR__.'/includes/header.php';
?>
<div class="page-heading"><div><span class="eyebrow">Instructor workspace</span><h1>Grading &amp; publishing</h1><p class="muted">Review answers, adjust marks, and publish final results.</p></div></div>
<?php foreach($errors as $error):?><div class="alert alert-error"><?=e($error)?></div><?php endforeach; ?>
<?php if($attempt):?>
<section class="panel form-panel">
    <div class="section-title"><div><h2><?=e($attempt['full_name'])?> <span class="badge"><?=e($attempt['student_number']?:'Student')?></span></h2><p class="muted"><?=e($attempt['title'])?> · <?=e(format_date($attempt['submitted_at']))?> · current state <?=e($attempt['status'])?></p></div><strong><?=e($attempt['score']??'—')?> / <?=e($attempt['total_marks'])?></strong></div>
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>">
        <input type="hidden" name="attempt_id" value="<?=$attempt['id']?>">
        <?php foreach($answers as $a):?>
        <article class="review-answer">
            <div><span class="eyebrow"><?=e(str_replace('_',' ',$a['question_type']))?> · <?=e($a['points'])?> points</span><h3><?=e($a['question_text'])?></h3><p><strong>Student answer:</strong> <?=e($a['answer_text']??'No answer')?></p><p class="muted">Auto-match reference: <?=e($a['correct_answer'])?></p></div>
            <label>Awarded marks<input type="number" name="marks[<?=$a['answer_id']?>]" min="0" max="<?=e($a['points'])?>" step="0.01" required value="<?=e($a['awarded_marks']??0)?>"></label>
        </article>
        <?php endforeach;?>
        <div class="form-actions"><button class="button button-quiet" name="save" value="1">Save privately</button><button class="button" name="publish" value="1" data-confirm="Publish these marks to the student transcript?">Save &amp; publish result</button></div>
    </form>
    <form method="post" class="no-print" data-confirm="Permanently delete this attempt, all answers, and its result? This cannot be undone."><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="attempt_id" value="<?=$attempt['id']?>"><input type="hidden" name="task" value="delete_attempt"><button class="link-danger">Delete attempt/result</button></form>
</section>
<?php endif;?>
<section class="panel">
    <div class="section-title"><h2>Submitted attempts <span class="count-chip"><?=count($queue)?></span></h2></div>
    <div class="table-wrap"><table><thead><tr><th>Student</th><th>Exam</th><th>Submitted</th><th>Status</th><th>Score</th><th></th></tr></thead><tbody>
    <?php foreach($queue as $r):?><tr><td><?=e($r['full_name'])?><small class="table-sub"><?=e($r['student_number']?:'')?></small></td><td><?=e($r['title'])?></td><td><?=e(format_date($r['submitted_at']))?></td><td><span class="badge"><?=e($r['status'])?></span></td><td><?=e($r['score']??'—')?> / <?=e($r['total_marks'])?></td><td><a href="?id=<?=$r['id']?>">Review marks →</a></td></tr><?php endforeach;?>
    </tbody></table></div>
    <?php if(!$queue):?><div class="empty-state">There are no submitted attempts to review yet.</div><?php endif;?>
</section>
<?php require __DIR__.'/includes/footer.php'; ?>