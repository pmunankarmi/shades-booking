<?php
	include_once __DIR__ . "/../../core.php";
	include_once __DIR__ . "/../Auth.php";
	require __DIR__ . "/../../hosting/membership-customer-guard.php";

	const VALID_PASSWORD_REGEX = '/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[!@#$%^&*()-_+=])[A-Za-z\d!@#$%^&*()-_+=]{6,}$/';

	if($_SERVER["REQUEST_METHOD"] != "POST") {
	  	header('HTTP/1.0 500 Internal Server Error');
	  	echo json_encode(["Error" => "Unsupported request method."]);
		exit();
	}

	if($user->GetID() != 0) {
	  	header('HTTP/1.0 500 Internal Server Error');
	  	echo json_encode(["Error" => "You are already logged in."]);
		exit();
	}

	$errors = [];
	$username = isset($_POST['Username']) ? $_POST['Username'] : "";
	$password = isset($_POST['Password']) ? $_POST['Password'] : "";
	$passwordConfirm = isset($_POST['PasswordConfirm']) ? $_POST['PasswordConfirm'] : "";
	$marketing = (isset($_POST['Marketing'])) ? $_POST['Marketing'] : "";

	if(Authentication::DoesUsernameExist($username))
		array_push($errors, "An account already exists with the provided email address.");

	if($username == "")
		array_push($errors, "No username provided.");

	if(!preg_match(VALID_PASSWORD_REGEX, $password))
		array_push($errors, "Your password must contain at least 6 characters, include an upper and lower case character, and a special symbol.");

	if($password !== $passwordConfirm)
		array_push($errors, "Your password entries do not match.");

	if(strtolower($marketing) == "on")
		$marketing = 1;
	else
		$marketing = 0;

	if(!empty($errors))  {
		header('HTTP/1.0 501 Internal Server Error');
		echo Validators::OutputErrors($errors);
		exit();
	}

	$userId = Authentication::CreateUser($username, $password, $marketing);
	Cookie::CreateLogin($userId, 0);
	echo json_encode(["Success" => "Auth"]);
	exit();
?>