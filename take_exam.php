<?php
require_once __DIR__.'/includes/bootstrap.php';
require_role(['student']);

$examId=(int)($_GET['id']??$_POST['exam_id']??0);
$student=current_user()['id'];
$st=$pdo->prepare("SELECT e.*,s.name AS subject_name FROM exams e JOIN subjects s ON s.id=e.subject_id WHERE e.id=:id AND (e.status='published' OR EXISTS (SELECT 1 FROM attempts a WHERE a.exam_id=e.id AND a.student_id=:student AND a.status='in_progress'))");
$st->execute(['id'=>$examId,'student'=>$student]);
$exam=$st->fetch();
if(!$exam){http_response_code(404);exit('This examination is not currently available.');}

$st=$pdo->prepare('SELECT id,started_at,submitted_at,status FROM attempts WHERE exam_id=:exam AND student_id=:student');
$st->execute(['exam'=>$examId,'student'=>$student]);
$attempt=$st->fetch();
$errors=[];

if((!$attempt||$attempt['status']!=='in_progress')&&(strtotime($exam['available_from'])>time()||strtotime($exam['available_until'])<time())){http_response_code(404);exit('This examination is not currently available.');}

if($_SERVER['REQUEST_METHOD']==='POST'&&($_POST['task']??'')==='start'){
    verify_csrf();
    if(!$attempt){
        $st=$pdo->prepare('SELECT COUNT(*) FROM questions WHERE exam_id=:exam');
        $st->execute(['exam'=>$examId]);
        if(!(int)$st->fetchColumn()){
            $errors[]='This exam does not have any questions yet.';
        } else {
            $st=$pdo->prepare("INSERT INTO attempts(exam_id,student_id,started_at,status) VALUES(:exam,:student,NOW(),'in_progress')");
            try{$st->execute(['exam'=>$examId,'student'=>$student]);redirect('take_exam.php?id='.$examId);}catch(Throwable $e){log_exception($e);$errors[]='Your attempt could not be started.';}
        }
    }
}

if($_SERVER['REQUEST_METHOD']==='POST'&&($_POST['task']??'')==='submit'){
    verify_csrf();
    $st=$pdo->prepare('SELECT * FROM attempts WHERE id=:id AND student_id=:student AND exam_id=:exam FOR UPDATE');
    $pdo->beginTransaction();
    try{
        $st->execute(['id'=>(int)($_POST['attempt_id']??0),'student'=>$student,'exam'=>$examId]);
        $attempt=$st->fetch();
        if(!$attempt||$attempt['status']!=='in_progress')throw new RuntimeException('This attempt has already been submitted or is invalid.');
        $deadline=min(strtotime($attempt['started_at'])+((int)$exam['duration_minutes']*60),strtotime($exam['available_until']));
        $onTime=time()<=$deadline;
        $questionsStmt=$pdo->prepare('SELECT id,question_type,correct_answer,points FROM questions WHERE exam_id=:exam');
        $questionsStmt->execute(['exam'=>$examId]);
        $totalScore=0;
        $hasReview=false;
        $answers=$_POST['answers']??[];
        if(!is_array($answers))$answers=[];
        foreach($questionsStmt->fetchAll() as $q){
            $answer=$onTime?trim((string)($answers[$q['id']]??'')):'';
            $awarded=0.0;
            if(in_array($q['question_type'],['mcq','true_false','short_answer'],true)){
                $normalize=static fn($v)=>mb_strtolower(trim(preg_replace('/\s+/u',' ',(string)$v)));
                $awarded=$normalize($answer)===$normalize($q['correct_answer'])?(float)$q['points']:0.0;
                $totalScore+=(float)$awarded;
                if($q['question_type']==='short_answer')$hasReview=true;
            }
            $save=$pdo->prepare('INSERT INTO answers(attempt_id,question_id,answer_text,awarded_marks) VALUES(:attempt,:question,:answer,:marks)');
            $save->execute(['attempt'=>$attempt['id'],'question'=>$q['id'],'answer'=>$answer?:null,'marks'=>$awarded]);
        }
        $status=$hasReview?'pending_review':'graded';
        $up=$pdo->prepare('UPDATE attempts SET submitted_at=NOW(),score=:score,status=:status WHERE id=:id');
        $up->execute(['score'=>$totalScore,'status'=>$status,'id'=>$attempt['id']]);
        $pdo->commit();
        $message=$status==='pending_review'?'Your answers were submitted. Short-answer responses are awaiting instructor review.':'Your answers were submitted and automatically graded.';
        flash($onTime?'success':'error',$onTime?$message:'Time expired; answers received after the server deadline were not accepted.');
        redirect('results.php');
    }catch(Throwable $e){
        if($pdo->inTransaction())$pdo->rollBack();
        log_exception($e);
        $errors[]=$e instanceof RuntimeException?$e->getMessage():'Submission failed. Contact an instructor if the issue continues.';
    }
}

if($attempt&&$attempt['status']!=='in_progress'){flash('error','This one-attempt assessment has already been submitted.');redirect('results.php');}
$questions=[];
if($attempt){
    $st=$pdo->prepare('SELECT id,question_text,question_type,option_a,option_b,option_c,option_d,points FROM questions WHERE exam_id=:exam ORDER BY sort_order,id');
    $st->execute(['exam'=>$examId]);
    $questions=$st->fetchAll();
    $deadline=min(strtotime($attempt['started_at'])+(int)$exam['duration_minutes']*60,strtotime($exam['available_until']));
}

$pageTitle='Take examination';
require __DIR__.'/includes/header.php';
?>
<div class="page-heading">
    <div><span class="eyebrow"><?=e($exam['subject_name'])?></span><h1><?=e($exam['title'])?></h1><p class="muted"><?=e($exam['instructions']?:'Read each question carefully and submit before the countdown reaches zero.')?></p></div>
    <?php if($attempt):?><div class="timer-box"><small>TIME REMAINING</small><strong id="exam-timer" data-deadline="<?=$deadline?>">--:--</strong></div><?php endif;?>
</div>
<?php foreach($errors as $error):?><div class="alert alert-error"><?=e($error)?></div><?php endforeach;?>
<?php if(!$attempt):?>
<section class="panel start-panel">
    <div class="start-icon">✓</div><h2>Ready to begin?</h2>
    <p>This assessment allows one attempt. You will have <strong><?=e($exam['duration_minutes'])?> minutes</strong> to complete it. The timer begins immediately when you start.</p>
    <div class="exam-meta"><span>Total marks <strong><?=e($exam['total_marks'])?></strong></span><span>Pass mark <strong><?=e($exam['pass_marks'])?></strong></span></div>
    <form method="post" data-confirm="Start the examination now? Your attempt cannot be restarted."><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="task" value="start"><button class="button">Start examination</button></form>
</section>
<?php else:?>
<form method="post" id="exam-form">
    <input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="task" value="submit"><input type="hidden" name="attempt_id" value="<?=$attempt['id']?>"><input type="hidden" name="exam_id" value="<?=$examId?>">
    <div class="question-list">
    <?php foreach($questions as $i=>$q):?>
    <article class="panel question-card">
        <div class="question-number">QUESTION <?=str_pad((string)($i+1),2,'0',STR_PAD_LEFT)?><span><?=e($q['points'])?> pts</span></div>
        <h2><?=e($q['question_text'])?></h2>
        <?php if($q['question_type']==='mcq'):?><div class="choice-list"><?php foreach(['a','b','c','d'] as $key):?><label class="choice"><input type="radio" name="answers[<?=$q['id']?>]" value="<?=strtoupper($key)?>"><span><b><?=strtoupper($key)?></b><?=e($q['option_'.$key])?></span></label><?php endforeach;?></div>
        <?php elseif($q['question_type']==='true_false'):?><div class="choice-list"><label class="choice"><input type="radio" name="answers[<?=$q['id']?>]" value="true"><span>True</span></label><label class="choice"><input type="radio" name="answers[<?=$q['id']?>]" value="false"><span>False</span></label></div>
        <?php else:?><label>Your answer<textarea name="answers[<?=$q['id']?>]" rows="3" maxlength="1000" placeholder="Type your answer here"></textarea></label><?php endif;?>
    </article>
    <?php endforeach;?>
    </div>
    <div class="submit-bar"><span>Review your responses before submitting.</span><button class="button" type="submit" data-confirm="Submit your answers now? You cannot edit them afterward.">Submit exam</button></div>
</form>
<?php endif;?>
<?php require __DIR__.'/includes/footer.php'; ?>