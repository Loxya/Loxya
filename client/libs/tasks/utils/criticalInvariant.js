import colors from 'picocolors';

const criticalInvariant = (condition, message) => {
    if (condition) {
        return;
    }

    // eslint-disable-next-line prefer-template
    console.error(colors.red(message) + '\n\n');
    process.exit(1);
};

export default criticalInvariant;
