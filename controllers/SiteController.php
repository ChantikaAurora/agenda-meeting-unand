<?php

declare(strict_types=1);

namespace app\controllers;

use Yii;
use app\models\Agenda;
use app\models\ContactForm;
use app\models\LoginForm;
use app\services\AgendaStatusResolver;
use yii\captcha\CaptchaAction;
use yii\filters\AccessControl;
use yii\filters\VerbFilter;
use yii\base\Security;
use yii\mail\MailerInterface;
use yii\web\Controller;
use yii\db\Expression;
use yii\helpers\Url;
use yii\web\ErrorAction;
use yii\web\Response;

class SiteController extends Controller
{
    public function __construct(
        $id,
        $module,
        private readonly MailerInterface $mailer,
        private readonly Security $security,
        $config = [],
    ) {
        parent::__construct($id, $module, $config);
    }

    /**
     * {@inheritdoc}
     */
    public function behaviors(): array
    {
        return [
            'access' => [
                'class' => AccessControl::class,
                'only' => ['logout'],
                'rules' => [
                    [
                        'actions' => ['logout'],
                        'allow' => true,
                        'roles' => ['@'],
                    ],
                ],
            ],
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => [
                    'logout' => ['post'],
                ],
            ],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function actions(): array
    {
        return [
            'error' => [
                'class' => ErrorAction::class,
            ],
            'captcha' => [
                'class' => CaptchaAction::class,
                'fixedVerifyCode' => YII_ENV_TEST ? 'testme' : null,
                'transparent' => true,
            ],
        ];
    }

    public function actionIndex(): string
    {
        $this->layout = 'public';

        $this->view->params['publicWide'] = true;

        $sekarang = AgendaStatusResolver::sekarangDb();

        $agendas = Agenda::find()
            ->with(['lokasi', 'lokasi.unit'])
            ->andWhere(['deleted_at' => null])
            ->andWhere(['not', ['status' => Agenda::STATUS_DIBATALKAN]])
            ->andWhere(new Expression(
                AgendaStatusResolver::sqlTitikSelesai() . ' >= :sekarang',
                [':sekarang' => $sekarang]
            ))
            ->orderBy(['tanggal' => SORT_ASC, 'waktu_mulai' => SORT_ASC])
            ->limit(20)
            ->all();

        return $this->render('index', [
            'agendas' => $agendas,
            'menitSebelum' => Agenda::menitAbsensiDibuka(),
        ]);
    }

    private function tujuanSetelahLogin(): string
    {
        $returnUrl = Yii::$app->user->getReturnUrl();
        $beranda = rtrim((string) Yii::$app->homeUrl, '/');

        if ($returnUrl === null || rtrim((string) $returnUrl, '/') === $beranda) {
            return Url::to(['/dashboard/index']);
        }

        return $returnUrl;
    }

    /**
     * Login action.
     *
     * @return Response|string
     */
    public function actionLogin(): Response|string
    {
        $this->layout = 'login';

        if (!Yii::$app->user->isGuest) {
            return $this->goHome();
        }

        $model = new LoginForm($this->security);

        if ($model->load($this->request->post()) && $model->login()) {
            return $this->redirect($this->tujuanSetelahLogin());
        }

        $model->password = '';

        return $this->render('login', ['model' => $model]);
    }

    /**
     * Logout action.
     *
     * @return Response
     */
    public function actionLogout(): Response
    {
        Yii::$app->user->logout();

        return $this->goHome();
    }

    /**
     * Displays contact page.
     *
     * @return Response|string
     */
    public function actionContact(): Response|string
    {
        $model = new ContactForm();

        $contact = $model->load($this->request->post()) && $model->contact(
            $this->mailer,
            Yii::$app->params['adminEmail'],
            Yii::$app->params['senderEmail'],
            Yii::$app->params['senderName'],
        );

        if ($contact) {
            Yii::$app->session->setFlash(
                'success',
                'Thank you for contacting us. We will respond to you as soon as possible.',
            );

            return $this->refresh();
        }

        return $this->render('contact', ['model' => $model]);
    }

    /**
     * Displays about page.
     *
     * @return string
     */
    public function actionAbout(): string
    {
        return $this->render('about');
    }
}
