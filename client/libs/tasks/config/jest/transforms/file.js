import path from 'node:path';

export default {
    process(source, filename) {
        const assetFilename = JSON.stringify(path.basename(filename));
        return { code: `module.exports = ${assetFilename};` };
    },
};
