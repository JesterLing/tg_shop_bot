const path = require('path');
const HtmlWebpackPlugin = require('html-webpack-plugin');
const base = require('../webpack.config');

// The same admin panel for GitHub Pages: in-memory data instead of the server and # in addresses.
module.exports = (env, argv) => {
  const config = base(env, argv);
  config.entry = './demo/index.js';
  config.output = {
    path: path.resolve(__dirname, '../gh-pages/dist'),
    publicPath: 'auto',
    clean: true
  };
  config.resolve.alias = { 'react-router-dom$': path.resolve(__dirname, 'router.js') };
  config.plugins = config.plugins.filter((plugin) => !(plugin instanceof HtmlWebpackPlugin));
  config.plugins.push(
    new HtmlWebpackPlugin({
      template: './react-app/index.html',
      filename: '../index.html',
      publicPath: './dist/',
      hash: true
    })
  );
  return config;
};
