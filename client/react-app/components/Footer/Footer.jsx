import React from 'react';

import styles from './Footer.module.less';

export default function Footer() {
  return (
    <footer className="footer">
      <small>v{process.env.VERSION}</small> Створено з{' '}
      <i className={`petalicon petalicon-heart ${styles.heart}`}></i> від{' '}
      <a href="tg://user?name=@jester.ling">@jester.ling</a>
    </footer>
  );
}
