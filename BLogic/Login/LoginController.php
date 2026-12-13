<?php
namespace Login;
use PDO as PDO;

class LoginController
{
    public function loginForm($rLink='/admin')
    {
        $login = $_POST['login'] ?? '';
        $password = $_POST['pswd'] ?? '';
        $login = is_string($login) ? $login : '';
        $error = '';

        if (isset($_POST['login']) || isset($_POST['pswd'])) {
            if (empty($login) || !is_string($password) || empty($password)) {
                $error = 'Bitte geben Sie Ihren Benutzernamen und Ihr Passwort ein.';
            } else {
                $delete = ['<', '>'];
                if ($this->logUserIn(str_replace($delete, '', $login), str_replace($delete, '', $password))) {
                    header('Location: '.BASIS_URL.$rLink);
                    exit();
                }
                $error = 'Benutzername oder Passwort ist nicht korrekt.';
            }
        }

        header('Cache-Control: no-store');
        (new \Viewer\Viewer())->display('Login.twig', [
            'username' => $login,
            'error' => $error,
        ]);
    }

    private function logUserIn($login, $pswd)
    {
        $dbh = \MVC\DBFactory::getDBH();
        if (!$dbh) {
            echo "ho dbh<br>";
            return false;
        }

        try
        {
            $q = "SELECT *"
                ." FROM mtblogin"
                ." WHERE login=:login AND istAktiv=TRUE";

            $sth = $dbh->prepare($q);
            $sth->execute(array(':login'=>$login));
            $res = $sth->fetch(PDO::FETCH_ASSOC);

//if the login is founded
            if ($res !== false) {

                $hashPswd = hash('sha512', $res['salt'].$pswd);

                if($hashPswd === $res['pswd'])
                {
                    $tmpKeyHash = "";
                    $tmpKeyIsOk = FALSE;
                    while (!$tmpKeyIsOk)
                    {
                        $tmpKeyHash = md5(mt_rand());
                        $sth1 = $dbh->query("SELECT * FROM tmplogin WHERE tmpPswd='$tmpKeyHash'");
                        $tmpKeyIsOk = $sth1->fetchColumn() > 0 ? FALSE : TRUE;
                    }
                    $dbh->exec("INSERT INTO `tmplogin`(`mtId`, `tmpPswd`) VALUES ('".$res['mtId']."','".$tmpKeyHash."')ON DUPLICATE KEY UPDATE tmpPswd='".$tmpKeyHash."'");
                    setcookie('uTmpId', $res['mtId'], time()+36000, BASIS_URL ?: '/');//
                    setcookie('uTmpK', $tmpKeyHash, time()+36000, BASIS_URL ?: '/');//

                    return TRUE;
                }
                else
                {
                    return FALSE;
                }
            }
            else
            {
                return FALSE;
            }
        } catch (Exception $ex)
        {
            print $ex;
            return false;
        }
    }

    public function logout($link=BASIS_URL)
    {
        if (isset($_COOKIE['uTmpK'])) {
            setcookie('uTmpK', '', time()-3600, BASIS_URL?: '/');
            setcookie('uTmpId', '', time()-3600, BASIS_URL?: '/');
        }
        if(empty($link)){
            $link = '/';
        }
        header('Location: '.$link);
        exit();
    }
}
