import React, { useState } from 'react';

import { NavLink } from 'react-router-dom';

import styles from './Navigation.module.less';

export const NavigationTop = () => {
  const [mobileMenu, setmobileMenu] = useState(false);
    return(
    <nav className={styles.mainNav}>
      <div className={styles.mabileMainNav} onClick={() => setmobileMenu(!mobileMenu)}> <i className={`petalicon ${mobileMenu ? 'petalicon-cross': 'petalicon-list'}`}></i> {mobileMenu && 'Закрити' || 'Меню' }</div>
			<ul className={mobileMenu ? styles.show: ''}>
				<li><NavLink to="/dashboard" className={({ isActive }) => isActive ? styles.active : ""}>Головна</NavLink></li>
				<li><NavLink to="/categories" className={({ isActive }) => isActive ? styles.active : ""}>Категорії</NavLink></li>
        <li><NavLink to="/goods" className={({ isActive }) => isActive ? styles.active : ""}>Товари</NavLink></li>
        <li><NavLink to="/purchases" className={({ isActive }) => isActive ? styles.active : ""}>Покупки</NavLink></li>
        <li><NavLink to="/settings" className={({ isActive }) => isActive ? styles.active : ""}>Налаштування</NavLink></li>
			</ul>
		</nav>
    );
}

export const NavigationLeft = () => {
  return (
      <nav className={styles.sideNav}>
      <h5 className={styles.sideNavHeader}>Меню</h5>
      <ul>
        <li><NavLink to="/dashboard" className={({ isActive }) => isActive ? styles.active : ""}><i className="petalicon petalicon-home"></i> Головна</NavLink></li>
        <li><NavLink to="/categories" className={({ isActive }) => isActive ? styles.active : ""}><i className="petalicon petalicon-list"></i> Категорії</NavLink></li>
        <li><NavLink to="/goods" className={({ isActive }) => isActive ? styles.active : ""}><i className="petalicon petalicon-tile"></i> Товари</NavLink></li>
        <li><NavLink to="/purchases" className={({ isActive }) => isActive ? styles.active : ""}><i className="petalicon petalicon-cart"></i> Покупки</NavLink></li>
        <li><NavLink to="/settings" className={({ isActive }) => isActive ? styles.active : ""}><i className="petalicon petalicon-tools"></i> Налаштування</NavLink></li>
      </ul>
      </nav>
  );
};
