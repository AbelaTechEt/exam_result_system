<?php
require_once __DIR__ . '/includes/bootstrap.php';
if (current_user()) redirect('dashboard.php');

$errors=[];
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    $emailInput=$_POST['email']??'';
    $password=$_POST['password']??'';
    $emailInput=is_string($emailInput)?trim($emailInput):'';
    $password=is_string($password)?$password:'';
    $email=filter_var($emailInput,FILTER_VALIDATE_EMAIL);
    $email=$email!==false?strtolower($email):null;
    $remoteAddress=$_SERVER['REMOTE_ADDR']??'';
    $packedAddress=is_string($remoteAddress)?@inet_pton($remoteAddress):false;

    if(strlen($loginRateLimitSecret)<32||$packedAddress===false){
        error_log('Login rate-limit configuration or client address is invalid.');
        http_response_code(503);
        $errors[]='Sign-in is temporarily unavailable. Please try again later.';
    }else{
        $buckets=[['type'=>'ip','hash'=>login_rate_limit_bucket_hash('ip',bin2hex($packedAddress),$loginRateLimitSecret)]];
        $accountHash=$email!==null?login_rate_limit_bucket_hash('account',$email,$loginRateLimitSecret):null;
        if($accountHash!==null)$buckets[]=['type'=>'account','hash'=>$accountHash];

        try{
            cleanup_login_attempts($pdo);
            if(login_rate_limit_status($pdo,$buckets)>0){
                $errors[]='The email or password is incorrect.';
            }else{
                $user=null;
                if($email!==null&&$password!==''){
                    $stmt=$pdo->prepare('SELECT id,full_name,email,password_hash,role,student_number,avatar,is_active FROM users WHERE email=:email LIMIT 1');
                    $stmt->execute(['email'=>$email]);
                    $user=$stmt->fetch();
                }
                $dummyPasswordHash='$2y$10$K4Kzerir18MYmVAZ2c0PWerGX7GEGov8CtXWKlrebrdcmSRTb.77y';
                $isActiveUser=$user&&(int)$user['is_active'];
                $passwordHash=$isActiveUser?$user['password_hash']:$dummyPasswordHash;
                $passwordVerified=password_verify($password,$passwordHash);
                if(!$isActiveUser||!$passwordVerified){
                    record_login_failure($pdo,$buckets);
                    $errors[]='The email or password is incorrect.';
                }else{
                    if(!@session_regenerate_id(true)){
                        http_response_code(503);
                        $errors[]='Sign-in is temporarily unavailable. Please try again later.';
                    }else{
                        reset_account_login_failures($pdo,$accountHash);
                        unset($user['password_hash'],$user['is_active']);
                        $_SESSION['user']=$user;
                        flash('success','Welcome back, '.$user['full_name'].'.');
                        redirect('dashboard.php');
                    }
                }
            }
        }catch(Throwable $exception){
            error_log('Login rate limiting or authentication failed; details withheld.');
            http_response_code(503);
            $errors=['Sign-in is temporarily unavailable. Please try again later.'];
        }
    }
}

$pageTitle='Sign in';
require __DIR__.'/includes/header.php';
?>
<section class="auth-layout">
    <div class="auth-aside">
        <span class="eyebrow">A smarter way to assess</span>
        <h1>Learning outcomes, made clear.</h1>
        <p>Secure online examinations and transparent results in one academic workspace.</p>
        <div class="auth-stat"><strong>01</strong><span>Sign in securely<br>with your academic account</span></div>
    </div>
    <div class="panel auth-card">
        <h2>Welcome back</h2>
        <p class="muted">Sign in to continue to ExamFlow.</p>
        <?php foreach($errors as $error): ?><div class="alert alert-error"><?=e($error)?></div><?php endforeach; ?>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>">
            <label>Email address<input name="email" type="email" required maxlength="190" autocomplete="username" value="<?=e($_POST['email']??'')?>"></label>
            <label>Password<span class="password-field"><input id="login-password" name="password" type="password" required autocomplete="current-password"><button class="password-toggle" type="button" data-password-toggle aria-controls="login-password" aria-label="Show password" aria-pressed="false"><svg class="password-icon password-icon-show" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg><svg class="password-icon password-icon-hide" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" hidden><path d="m3 3 18 18"/><path d="M10.6 10.6a2 2 0 0 0 2.8 2.8"/><path d="M9.9 5.2A10.8 10.8 0 0 1 12 5c6.4 0 10 7 10 7a14.8 14.8 0 0 1-3.1 3.9"/><path d="M6.6 6.6C3.7 8.5 2 12 2 12s3.6 7 10 7a10.7 10.7 0 0 0 4.1-.8"/></svg></button></span></label>
            <button class="button full" type="submit">Sign in</button>
        </form>
        <p class="form-foot">New student? <a href="register.php">Create an account</a></p>
    </div>
</section>
<?php require __DIR__.'/includes/footer.php'; ?>