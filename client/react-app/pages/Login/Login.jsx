import React, { useEffect, useRef, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { useSelector } from 'react-redux';

import useTitle from '../../hooks/useTitle';
import { useLoginBySecretMutation } from '../../service/API';
import { useActions } from '../../hooks/useActions';

import styles from './Login.module.less';

const LoginPage = () => {
  const { isAuth } = useSelector((state) => state.global);
  useTitle('Вхід');
  const { auth } = useActions();
  const navigate = useNavigate();
  const { secret } = useParams();
  const timer = useRef(null);
  const [message, setMessage] = useState(
    'Щоб увійти в панель адміністратора, надішліть боту команду /admin.'
  );
  const [tryLogin, { isLoading, isError, error }] = useLoginBySecretMutation();

  const onSuccessLogin = (payload) => {
    if (payload.type !== 'success' || !payload.refresh_token) {
      setMessage('Не вдалося увійти. Спробуйте ще раз.');
    } else {
      setMessage('Вхід виконано. Відкриваємо панель…');
      auth(payload);
      timer.current = setTimeout(() => navigate('/dashboard'), 1000);
    }
  };

  useEffect(() => {
    if (isAuth) navigate('/dashboard');
    if (secret) {
      tryLogin(secret).then(({ data }) => data && onSuccessLogin(data));
    }
    return () => clearTimeout(timer.current);
  }, []);

  return (
    <div className={styles.h100}>
      <div className={styles.topBlock}>
        <div className={styles.text}>
          {isLoading && 'Входимо…'}
          {isError && (error.data?.message || 'Не вдалося увійти.')}
          {!isLoading && !isError && message}
        </div>
      </div>
      <div className={styles.bottonBlock}></div>
    </div>
  );
};

export default LoginPage;
